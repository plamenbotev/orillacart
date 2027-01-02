<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Infrastructure\WordPress\Hooks;

use OrillaCart\Integrations\Application\ApiKeys;
use OrillaCart\Integrations\Application\OAuthServer;
use OrillaCart\Integrations\Domain\KeyHolder;
use OrillaCart\Integrations\Infrastructure\WordPress\ApiKeyRequest;
use OrillaCart\Shared\Http\Routing\RouteCollection;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * A request to the shop's API (/wp-json/orillacart/v1/…) with a key ("Authorization: Bearer oc_…", or the
 * X-OrillaCart-Key header where the host drops Authorization) acts as the shop manager who made the key. It
 * sends no cookies, so it needs no nonce (orillacart_api_key_did_authenticate tells the nonce check). A key the
 * shop has not is refused (401), never served as a visitor. Cookies that come with a key are not asked about:
 * the key decides. Keys open the shop's API only, not WordPress's: the route is read as WordPress reads it (a
 * rest_route parameter wins over the path), and the route WordPress then dispatches is checked again. Only on
 * the front controller (index.php): wp-admin, admin-ajax.php, admin-post.php, wp-login.php and cron never take a key.
 *
 * The key's user is given only once WordPress serves the REST request (rest_api_init): WordPress asks who the user
 * is early (at init), and until the route is the shop's, other plugins' init and plugins_loaded handlers see a
 * visitor. At rest_api_init WordPress is asked again, and from then on the key's user is the request's.
 *
 * What a key saves as a post's content is cleaned of scripts, whoever its user is (cleaned()).
 */
#[AsHook('determine_current_user', method: 'asked', filter: true, priority: 1, anySite: true)]
#[AsHook('determine_current_user', method: 'user', filter: true, priority: 25, anySite: true)]
#[AsHook('rest_authentication_errors', method: 'errors', filter: true, priority: 20)]
#[AsHook('rest_pre_dispatch', method: 'dispatching', filter: true, priority: 1, arguments: 3)]
#[AsHook('rest_api_init', method: 'serving', priority: 0)]
#[AsHook('set_current_user', method: 'cleaned', priority: 20, anySite: true)]
#[AsHook('application_password_did_authenticate', method: 'password', anySite: true)]
final readonly class ApiKeyAuthentication
{
    public function __construct(
        private ApiKeys $keys,
        private OAuthServer $oauth,
        private ApiKeyRequest $request,
    ) {}

    public function user(mixed $userId): mixed
    {
        $this->request->key = null;
        $this->request->refused = false;
        $secret = self::secret();
        if ($secret === null || !self::shopApi()) {
            return $userId;
        }
        if (!self::restServed()) {
            $this->request->deferred = true;

            return $userId;
        }
        $this->request->deferred = false;
        // An OAuth access token an AI assistant's app was given, or one of the shop's keys.
        $key = str_starts_with($secret, 'oat_') ? $this->oauth->authenticate($secret) : $this->keys->authenticate($secret);
        if ($key === null || get_userdata($key->userId) === false) {
            $this->request->refused = true;

            return $userId;
        }
        $this->request->key = $key;
        // The key decides who this is, whatever cookies came too: WordPress's REST check would otherwise log out
        // a request with a login cookie and no nonce.
        $GLOBALS['wp_rest_auth_cookie'] = false;
        do_action('orillacart_api_key_did_authenticate', $key->userId, $key->keyId);

        return $key->userId;
    }

    /**
     * WordPress asks who the user is: whether an application password says so is its answer to this asking (it
     * answers after this, and before the key is read), not one it gave before.
     */
    public function asked(mixed $userId): mixed
    {
        $this->request->password = false;

        return $userId;
    }

    /** WordPress logged the request in with an application password: an app's request, as one with a key is. */
    public function password(): void
    {
        $this->request->password = true;
    }

    /**
     * WordPress serves the REST request now: the user it found before, without the key, is asked for again, so the
     * key's user is the one the route runs as.
     */
    public function serving(): void
    {
        if (!$this->request->deferred) {
            return;
        }
        $this->request->deferred = false;
        $GLOBALS['current_user'] = null;
        wp_get_current_user();
    }

    /**
     * What a key writes into a page or a product is cleaned as a shop manager's is, an administrator's key too
     * (WordPress has just decided by the user, kses_init): the words come from an assistant that read the shop's
     * orders and reviews, not from the administrator's own hands, and a script in a draft would run in the
     * session of whoever previews it.
     */
    public function cleaned(): void
    {
        if ($this->request->key !== null) {
            kses_init_filters();
        }
    }

    public function errors(mixed $errors): mixed
    {
        if ($this->request->refused && self::shopApi()) {
            return new \WP_Error('orillacart_invalid_api_key', __('The API key is not one the shop has.', 'orillacart'), ['status' => 401]);
        }

        return $errors;
    }

    /**
     * A request a key authenticated reaches the shop's routes only, whatever its address said, and of them the one
     * door of whoever holds it (KeyHolder): an assistant's key or token the MCP endpoint only, where what the owner
     * chose for it holds (the tools it has, what it asks before doing); an integration's every route but that one.
     */
    public function dispatching(mixed $result, mixed $server, mixed $request): mixed
    {
        $key = $this->request->key;
        if ($key === null || !$request instanceof \WP_REST_Request) {
            return $result;
        }
        $mcp = $request->get_route() === '/' . RouteCollection::REST_NAMESPACE . '/mcp';
        if ($key->holder === KeyHolder::Assistant && !$mcp) {
            return new \WP_Error('orillacart_assistants_key_forbidden', __('This key is an AI assistant\'s: it opens the shop\'s MCP endpoint only. Make a key for an integration to call the shop\'s API.', 'orillacart'), ['status' => 403]);
        }
        if ($key->holder === KeyHolder::Integration && $mcp) {
            return new \WP_Error('orillacart_integrations_key_forbidden', __('This key is an integration\'s: it calls the shop\'s API, not the MCP endpoint. Make a key for an assistant, or connect the assistant\'s app to the shop.', 'orillacart'), ['status' => 403]);
        }
        if (self::ours($request->get_route())) {
            return $result;
        }

        return new \WP_Error('orillacart_api_key_forbidden', __('API keys open the shop\'s API only.', 'orillacart'), ['status' => 403]);
    }

    private static function secret(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        if (\is_string($header) && preg_match('/^Bearer\s+((?:oc|oat)_\S+)$/iD', trim($header), $match) === 1) {
            return $match[1];
        }
        $own = $_SERVER['HTTP_X_ORILLACART_KEY'] ?? null;

        return \is_string($own) && str_starts_with(trim($own), ApiKeys::PREFIX) ? trim($own) : null;
    }

    /** Whether the request is for the shop's own routes: keys open nothing else. */
    private static function shopApi(): bool
    {
        // Only the REST front controller serves the shop's API. admin-ajax.php, admin-post.php, wp-login.php, cron
        // and XML-RPC read no route but would still take the key's user as logged in: a key never opens them.
        if (!self::frontController()) {
            return false;
        }
        // As WP::parse_request(): a rest_route sent with the request wins over the one in the path.
        $given = $_POST['rest_route'] ?? $_GET['rest_route'] ?? null;
        if ($given !== null) {
            return \is_string($given) && self::ours($given);
        }
        $uri = \is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '';
        $path = wp_parse_url($uri, \PHP_URL_PATH);
        $base = rtrim((string) wp_parse_url(home_url('/'), \PHP_URL_PATH), '/') . '/' . rest_get_url_prefix();

        return \is_string($path) && str_starts_with($path, $base . '/') && self::ours(substr($path, \strlen($base)));
    }

    /** Whether WordPress is serving the REST request: its route was parsed, and the REST server is up. */
    private static function restServed(): bool
    {
        return (\defined('REST_REQUEST') && REST_REQUEST) || did_action('rest_api_init') > 0;
    }

    private static function frontController(): bool
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || \defined('XMLRPC_REQUEST') || \defined('IFRAME_REQUEST')) {
            return false;
        }
        $script = $_SERVER['SCRIPT_FILENAME'] ?? $_SERVER['SCRIPT_NAME'] ?? '';

        return \is_string($script) && basename($script) === 'index.php';
    }

    private static function ours(string $route): bool
    {
        return str_starts_with($route, '/' . RouteCollection::REST_NAMESPACE . '/') && !str_contains($route, '..');
    }
}
