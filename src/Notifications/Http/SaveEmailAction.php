<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\Dto\SaveEmail;
use OrillaCart\Notifications\Application\EmailEditor;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Writes an email as the shop wants it, in place of what it says now; it is sent so from then on. "pieces" is a list from
 * the first to the last, each an object with its "type": "heading" (text, level 1 or 2), "text" (text, size small, normal,
 * large or huge), "list" (items, numbered), "picture" (image, the media library's id; alt, width, to or url), "button"
 * (text, to a place's name or url; link true for a plain link), "columns" (columns, two or three lists of pieces; widths
 * equal, wide_first or wide_last), "line", "space" (height), "part" (part, a name the email offers). Headings, texts,
 * pictures and buttons take align left, center or right; headings and texts a color and a background, as #2271b1. A text
 * holds bold, italic and links as HTML, and values by name, {first_name}; ask for the email first to see which.
 */
#[Tool(risk: Tool::CUSTOMERS)]
#[Route('/emails/{name}', methods: ['PUT'], capability: Capability::SETTINGS, requirements: ['name' => '[a-z0-9_-]+'])]
final readonly class SaveEmailAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailEditor $editor,
        private RequestMapper $input,
        private JsonResponder $responder,
        private Authorization $authorization,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->editor->save(PathParameter::string($request, 'name'), $this->input->body($request, SaveEmail::class), $this->authorization->userId()));
    }
}
