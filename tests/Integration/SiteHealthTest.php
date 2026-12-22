<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Packages\Infrastructure\WordPress\Admin\ExtensionFilesHealth;
use OrillaCart\Packages\Infrastructure\WordPress\UploadedAssetFiles;
use OrillaCart\Platform\WordPress\Logging\DebugLogHealth;

/**
 * Tools → Site Health on the wp-env site: each of the shop's checks runs and says something, and Info lists
 * what they know under OrillaCart.
 */
final class SiteHealthTest extends RestTestCase
{
    public function testTheShopsChecksRunAndInfoListsThem(): void
    {
        $tests = apply_filters('site_status_tests', ['direct' => [], 'async' => []]);
        self::assertIsArray($tests);
        self::assertIsArray($tests['direct']);
        $ours = array_filter($tests['direct'], static fn(string $id): bool => str_starts_with($id, 'orillacart_'), ARRAY_FILTER_USE_KEY);
        self::assertSame(['orillacart_cache', 'orillacart_database', 'orillacart_downloads', 'orillacart_jobs', 'orillacart_paypal'], array_values(array_intersect(['orillacart_cache', 'orillacart_database', 'orillacart_downloads', 'orillacart_jobs', 'orillacart_paypal'], array_keys($ours))));

        $statuses = [];
        foreach ($ours as $id => $test) {
            self::assertIsArray($test);
            self::assertIsCallable($test['test']);
            $result = ($test['test'])();
            self::assertIsArray($result);
            self::assertSame($id, $result['test']);
            self::assertContains($result['status'], ['good', 'recommended', 'critical'], $id);
            self::assertNotSame('', $result['label'], $id);
            $statuses[$id] = $result['status'];
        }
        self::assertSame('good', $statuses['orillacart_database'] ?? null, 'the test site is migrated');
        self::assertArrayHasKey('orillacart_extension_files', $statuses, 'OrillaCart Extensions checks what is its own');
        self::assertSame('good', $statuses['orillacart_extension_programs'] ?? null);

        $info = apply_filters('debug_information', []);
        self::assertIsArray($info);
        $section = $info['orillacart'] ?? null;
        self::assertIsArray($section);
        self::assertIsArray($section['fields']);
        self::assertArrayHasKey('jobs_runner', $section['fields']);
        self::assertArrayHasKey('database_pending', $section['fields']);
        $extensions = $info['orillacart_extensions'] ?? null;
        self::assertIsArray($extensions);
        self::assertIsArray($extensions['fields']);
        self::assertArrayHasKey('refuses', $extensions['fields']);
    }

    /**
     * PLAN 966: the extensions' folder is probed over HTTP as a browser sees it. The test site's Apache reads the
     * folder's .htaccess; a server that does not (nginx) is critical and is shown the rule that does the same.
     */
    public function testTheExtensionsFolderIsProbedAndAServerThatServesEverythingIsShownTheRule(): void
    {
        // From the command-line container the site's own address is the host's: send the probe to the web server.
        $site = untrailingslashit((string) wp_upload_dir(null, false)['baseurl']);
        $home = (string) preg_replace('~^(https?://[^/]+).*$~', '$1', $site);
        $route = static fn(mixed $pre, array $args, string $url): mixed => str_starts_with($url, $home . '/') ? self::fetch('http://tests-wordpress' . substr($url, \strlen($home))) : $pre;
        add_filter('pre_http_request', $route, 10, 3);
        $files = new UploadedAssetFiles();
        $assets = self::kernel()->container()->get(\OrillaCart\Packages\Application\ExtensionAssets::class);
        self::assertInstanceOf(\OrillaCart\Packages\Application\ExtensionAssets::class, $assets);
        try {
            $serving = $files->serving(true);
        } finally {
            remove_filter('pre_http_request', $route, 10);
        }
        self::assertTrue($serving['refuses'], 'Apache reads the .htaccess: only the shop\'s files');
        self::assertIsBool($serving['headers']);
        // wp-env's Apache has no mod_headers: the files go without nosniff and the SVG policy, which is said.
        self::assertSame($serving['headers'] ? 'good' : 'recommended', new ExtensionFilesHealth($files, $assets)->check()['status']);
        self::assertStringContainsString('location ^~ /wp-content/uploads/orillacart/extensions/ {', $serving['rule']);

        set_transient('orillacart_extension_files_check', ['refuses' => false, 'headers' => null], 60);
        try {
            $found = new ExtensionFilesHealth($files, $assets)->check();
            self::assertStringContainsString('deny all;', $found['description']);
            self::assertSame('critical', $found['status']);
        } finally {
            delete_transient('orillacart_extension_files_check');
        }
        self::assertDirectoryDoesNotExist(wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/0probe', 'the probe leaves nothing behind');
    }

    /**
     * A GET as WordPress answers it, sent with curl: the test site blocks requests to other hosts than its own.
     *
     * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}}
     */
    private static function fetch(string $url): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [\CURLOPT_RETURNTRANSFER => true, \CURLOPT_HEADER => true, \CURLOPT_TIMEOUT => 5]);
        $raw = curl_exec($curl);
        self::assertIsString($raw, curl_error($curl));
        $size = curl_getinfo($curl, \CURLINFO_HEADER_SIZE);
        $headers = [];
        foreach (explode("\r\n", substr($raw, 0, $size)) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return ['headers' => $headers, 'body' => substr($raw, $size), 'response' => ['code' => curl_getinfo($curl, \CURLINFO_RESPONSE_CODE), 'message' => '']];
    }

    public function testALogTheWebServerHandsOutIsCriticalAndOneItRefusesIsNot(): void
    {
        $file = DebugLogHealth::logFile();
        if ($file === null || DebugLogHealth::webAddress($file, ABSPATH, site_url('/')) === null) {
            self::markTestSkipped('The test site logs outside the site.');
        }
        $existed = is_file($file);
        $written = !$existed || filesize($file) === 0;
        if ($written) {
            file_put_contents($file, "[10-Nov-2026 12:00:00 UTC] PHP Notice: a line\n", FILE_APPEND);
        }
        $start = (string) file_get_contents($file, false, null, 0, 512);
        try {
            $served = new DebugLogHealth(static fn(string $url): string => $start)->check();
            self::assertSame('critical', $served->status);

            $refused = new DebugLogHealth(static fn(string $url): string => '')->check();
            self::assertSame('good', $refused->status);

            $aPageOfItsOwn = new DebugLogHealth(static fn(string $url): string => '<!doctype html><title>Not found</title>')->check();
            self::assertSame('good', $aPageOfItsOwn->status);
        } finally {
            if ($written) {
                $existed ? file_put_contents($file, '') : unlink($file);
            }
        }
    }
}
