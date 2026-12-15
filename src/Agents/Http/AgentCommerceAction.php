<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Http;

use OrillaCart\Agents\Application\AgentCommerceSwitch;
use OrillaCart\Agents\Application\AgentEndpoints;
use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\AgentLinkSettings;
use OrillaCart\Agents\Application\AgentsWork;
use OrillaCart\Agents\Application\LinkEndpoints;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Shop › Integrations: whether shoppers' agents buy here (design 75), and where they find the shop. */
#[Route('/agent-commerce', methods: ['GET', 'PUT'], capability: Capability::MANAGE_SHOP)]
#[Tool(risk: Tool::OPENING, method: 'PUT', wholeBody: ['on' => 'whether shoppers\' AI agents may buy here, through the Universal Commerce Protocol', 'signatures_required' => 'whether only agents that sign their requests are served; off, a signature is checked when a request has one', 'linking' => 'whether buyers may link their account to a platform\'s agents, which then shop as them: their prices, addresses and orders', 'link_platforms' => 'the hosts of the platforms that may ask a buyer to link, a list; a platform taken off it keeps no link'])]
final readonly class AgentCommerceAction implements RequestHandlerInterface
{
    public function __construct(
        private AgentCommerceSwitch $switch,
        private AgentEndpoints $endpoints,
        private JsonResponder $responder,
        private AgentsWork $work,
        private AgentLinkSettings $linking,
        private AgentLinks $links,
        private LinkEndpoints $linkEndpoints,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'PUT') {
            $body = json_decode((string) $request->getBody(), true);
            $on = \is_array($body) ? ($body['on'] ?? null) : null;
            $signed = \is_array($body) ? ($body['signatures_required'] ?? null) : null;
            $linking = \is_array($body) ? ($body['linking'] ?? null) : null;
            $platforms = \is_array($body) ? ($body['link_platforms'] ?? null) : null;
            if (($on === null && $signed === null && $linking === null && $platforms === null) || ($on !== null && !\is_bool($on)) || ($signed !== null && !\is_bool($signed)) || ($linking !== null && !\is_bool($linking))) {
                throw new HttpException(422, 'orillacart_invalid', 'Say on, signatures_required or linking: true or false, or link_platforms: a list of hosts.');
            }
            $hosts = $platforms === null ? null : self::hosts($platforms);
            if ($on !== null) {
                $this->switch->set($on);
            }
            if ($signed !== null) {
                $this->switch->requireSignatures($signed);
            }
            if ($linking !== null) {
                $this->linking->set($linking);
            }
            if ($hosts !== null) {
                $this->linking->setPlatforms($hosts);
                // A platform taken off the list keeps no link.
                $this->links->keepOnly();
            }
        }

        return $this->responder->exact([
            'on' => $this->switch->on(),
            'signatures_required' => $this->switch->signaturesRequired(),
            // Design 76: whether buyers may link their account, to which platforms, and whether this site can
            // offer it at all (it needs pretty permalinks and https).
            'linking' => $this->linking->on(),
            'link_platforms' => $this->linking->platforms(),
            'linking_available' => $this->linkEndpoints->issuer() !== null,
            'version' => Ucp::VERSION,
            'profile' => $this->endpoints->profile(),
            'rest' => $this->endpoints->rest(),
            'mcp' => $this->endpoints->mcp(),
            // What agents did here lately, and what stopped them (PLAN 695).
            'activity' => $this->work->overview(),
        ]);
    }

    /**
     * The platforms as the owner named them, each a host: a web address or a name in capitals is read as its
     * host; anything else is refused, not dropped, so the owner sees the list was not taken.
     *
     * @return list<string>
     */
    private static function hosts(mixed $given): array
    {
        if (!\is_array($given) || \count($given) > AgentLinkSettings::MOST_PLATFORMS) {
            throw new HttpException(422, 'orillacart_invalid', \sprintf('link_platforms is a list of at most %d hosts.', AgentLinkSettings::MOST_PLATFORMS));
        }
        $hosts = [];
        foreach ($given as $entry) {
            $text = \is_string($entry) ? strtolower(trim($entry)) : '';
            $host = str_contains($text, '://') ? parse_url($text, \PHP_URL_HOST) : $text;
            if (!\is_string($host) || preg_match(AgentLinkSettings::HOST, $host) !== 1) {
                throw new HttpException(422, 'orillacart_invalid', \sprintf('"%s" is not a platform\'s host, such as agents.example.com.', \is_string($entry) ? mb_substr($entry, 0, 100) : ''));
            }
            $hosts[] = $host;
        }

        return array_values(array_unique($hosts));
    }
}
