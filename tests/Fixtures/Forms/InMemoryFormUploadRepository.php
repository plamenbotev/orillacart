<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Forms;

use OrillaCart\Forms\Domain\FormUpload;
use OrillaCart\Forms\Domain\FormUploadRepository;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryFormUploadRepository implements FormUploadRepository
{
    use WrittenInTransactions;

    /** @var array<int, FormUpload> */
    public array $uploads = [];
    private int $next = 1;

    public function find(int $id): ?FormUpload
    {
        return $this->uploads[$id] ?? null;
    }

    public function withToken(string $token): ?FormUpload
    {
        foreach ($this->uploads as $upload) {
            if ($upload->tokenHash() === IssuedTokens::digest($token)) {
                return $upload;
            }
        }

        return null;
    }

    public function withTokenHash(string $hash): ?FormUpload
    {
        foreach ($this->uploads as $upload) {
            if ($upload->tokenHash() === $hash) {
                return $upload;
            }
        }

        return null;
    }

    public function sentBy(string $sender, \DateTimeImmutable $since): int
    {
        $sent = new \ReflectionProperty(FormUpload::class, 'sender');

        return array_sum(array_map(static fn(FormUpload $upload): int => $sent->getValue($upload) === $sender && $upload->createdAt() >= $since ? $upload->size() : 0, $this->uploads));
    }

    public function ofOrder(int $orderId): array
    {
        return array_values(array_filter($this->uploads, static fn(FormUpload $upload): bool => $upload->orderId() === $orderId));
    }

    public function untakenBefore(\DateTimeImmutable $sent, \DateTimeImmutable $held, int $limit): array
    {
        return \array_slice(array_values(array_filter($this->uploads, static fn(FormUpload $upload): bool => $upload->orderId() === null && ($upload->heldAt() === null ? $upload->createdAt() < $sent : $upload->heldAt() < $held))), 0, $limit);
    }

    public function untakenBytes(): int
    {
        return array_sum(array_map(static fn(FormUpload $upload): int => $upload->orderId() === null && $upload->heldAt() === null ? $upload->size() : 0, $this->uploads));
    }

    public function unorderedBytes(): int
    {
        return array_sum(array_map(static fn(FormUpload $upload): int => $upload->orderId() === null ? $upload->size() : 0, $this->uploads));
    }

    public function save(FormUpload $upload): void
    {
        $this->written('An upload');
        MappedKeys::refuseDuplicate($upload, $this->uploads);
        $id = new \ReflectionProperty(FormUpload::class, 'id');
        if ($id->getValue($upload) === null) {
            $id->setValue($upload, $this->next++);
        }
        $this->uploads[$upload->id()] = $upload;
    }

    public function remove(FormUpload $upload): void
    {
        $this->written('An upload');
        unset($this->uploads[$upload->id()]);
    }
}
