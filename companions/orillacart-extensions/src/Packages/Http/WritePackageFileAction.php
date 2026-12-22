<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Http;

use OrillaCart\Packages\Application\Dto\WriteFile;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Writes one file of an extension (a script ending in .ocs, or a template under templates/), making it when it is
 * not there. Sent with `new: true` it only makes one: a path the extension has already is refused with 409
 * orillacart_extension_file_exists, and that file is kept. An enabled extension keeps running its old files until
 * it is enabled again; the answer's findings are the static check of the new ones. What is written reaches no one
 * until a manager enables it, which asks, so the assistant does not ask for each file (an import replaces them all
 * unasked too); every write is kept as a version.
 */
#[Route('/extensions/{id}/files/{path}', methods: ['PUT'], capability: Capability::EXTENSIONS, requirements: ['id' => '[a-z][a-z0-9_]*', 'path' => '.+'])]
#[Tool(unasked: 'one file of an extension, kept as a version; nothing runs until enabled, which asks')]
final readonly class WritePackageFileAction implements RequestHandlerInterface
{
    public function __construct(private PackageService $packages, private RequestMapper $input, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $path = $request->getAttribute('path');
        $write = $this->input->body($request, WriteFile::class);
        // A new file at a path the extension has is refused with 409 (PackageFileExists, a Conflict).
        return $this->responder->ok($this->packages->writeFile(ShowPackageAction::id($request), \is_string($path) ? rawurldecode($path) : '', $write->content, $write->new));
    }
}
