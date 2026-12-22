<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Http;

use OrillaCart\Packages\Application\Dto\PackageExport;
use OrillaCart\Packages\Application\PackageAlreadyInstalled;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Puts an exported extension in place as a draft, when no extension has its id. POST /extensions/{id}/import
 * replaces the files of the installed one with that id instead (it keeps running its old files until enabled
 * again), and forgets its secrets, and what it cached, unless `keep_secrets=1` says these are its own new files (PLAN 965).
 */
#[Tool(path: '/extensions/import', unasked: 'a new extension\'s files put in place as a draft; nothing runs until enabled, which asks, and an installed one is replaced only by replace_extension, which asks')]
#[Tool(path: '/extensions/{id}/import', name: 'replace_extension', description: 'Replaces the files of the installed extension with this id by an exported extension\'s. It keeps running its old files until enabled again. Its secrets are forgotten unless keep_secrets=1 says the files are its own new version.', risk: Tool::CHANGES)]
#[Route('/extensions/import', methods: ['POST'], capability: Capability::EXTENSIONS)]
#[Route('/extensions/{id}/import', methods: ['POST'], capability: Capability::EXTENSIONS, requirements: ['id' => '[a-z][a-z0-9_]*'])]
final readonly class ImportPackageAction implements RequestHandlerInterface
{
    public function __construct(private PackageService $packages, private RequestMapper $input, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $export = $this->input->body($request, PackageExport::class);
        $replaced = $request->getAttribute('id');
        if (!\is_string($replaced)) {
            try {
                return $this->responder->ok($this->packages->import($export), 201);
            } catch (PackageAlreadyInstalled $e) {
                throw self::installed($e);
            }
        }
        if ($export->id !== $replaced) {
            throw HttpException::invalidInput([['field' => 'id', 'message' => \sprintf('The file is the extension "%s": it replaces only the extension it names.', $export->id)]]);
        }

        return $this->responder->ok($this->packages->import($export, true, self::keepsSecrets($request)));
    }

    /** 409, with the installed extension the screen names when it asks whether to replace it. */
    public static function installed(PackageAlreadyInstalled $e): HttpException
    {
        return new HttpException(409, $e->errorCode, $e->text, ['extension' => ['id' => $e->id, 'name' => $e->name]], $e);
    }

    /** Whether the replacing request says the files are the extension's own new version: `keep_secrets=1`, nothing else. */
    public static function keepsSecrets(ServerRequestInterface $request): bool
    {
        return \in_array($request->getQueryParams()['keep_secrets'] ?? null, ['1', 'true'], true);
    }
}
