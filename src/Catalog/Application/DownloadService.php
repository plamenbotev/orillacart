<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\DownloadView;
use OrillaCart\Catalog\Application\Dto\UploadDownload;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Domain\Event\DownloadRemoved;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Shared\Files\PrivateFiles;
use OrillaCart\Shared\Files\StorageCheck;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The files buyers of a product may download, kept in the shop's private file store. The product is read and
 * saved in one of the shop's transactions (PLAN 1149): one saved meanwhile is read again, never written over.
 */
final readonly class DownloadService
{
    public const int MAX_SIZE = 1024 ** 3;

    public function __construct(
        private ProductRepository $products,
        private PrivateFiles $files,
        private EventDispatcherInterface $events,
        private ProductTranslations $translations,
        private Transactions $transactions,
    ) {}

    /**
     * @throws ProductNotFound      also for a product whose commerce details were never saved
     * @throws CatalogRuleViolation for a file that cannot be stored
     */
    public function add(int $productId, UploadDownload $command): DownloadView
    {
        $productId = $this->translations->original($productId);
        // Refused before the file is stored, for a product that has no commerce details.
        $this->product($productId);
        try {
            $stored = $this->files->store($command->temporaryPath, $command->filename);
        } catch (\RuntimeException $e) {
            throw new CatalogRuleViolation('The file could not be stored. ' . $e->getMessage(), 'orillacart_download_not_stored', $e);
        }
        try {
            return $this->transactions->runRetrying(function () use ($productId, $stored): DownloadView {
                $product = $this->product($productId);
                $file = $product->addDownload($stored->filename, $stored->key, $stored->mimeType, $stored->size);
                $this->products->save($product);

                return DownloadView::fromFile($file);
            });
        } catch (\Throwable $e) {
            // The product does not offer it: the file stored for it goes again.
            $this->files->delete($stored->key);

            throw $e;
        }
    }

    /**
     * @throws ProductNotFound
     * @throws CatalogRuleViolation for a file that is not the product's
     */
    public function rename(int $productId, int $fileId, string $name): DownloadView
    {
        $productId = $this->translations->original($productId);

        return $this->transactions->runRetrying(function () use ($productId, $fileId, $name): DownloadView {
            $product = $this->product($productId);
            $file = $product->download($fileId);
            $file->rename($name);
            $this->products->save($product);

            return DownloadView::fromFile($file);
        });
    }

    /**
     * The product stops offering the file; buyers who have it keep their downloads.
     *
     * @throws ProductNotFound
     * @throws CatalogRuleViolation for a file that is not the product's
     */
    public function remove(int $productId, int $fileId): void
    {
        $productId = $this->translations->original($productId);
        $key = $this->transactions->runRetrying(function () use ($productId, $fileId): string {
            $product = $this->product($productId);
            $file = $product->removeDownload($fileId);
            $this->products->save($product);

            return $file->storageKey();
        });
        // Once the product no longer offers it, kept: what listens may delete the file.
        $this->events->dispatch(new DownloadRemoved($key));
    }

    /** Where the files are kept, and whether the web server would hand them out by itself. */
    public function storage(bool $fresh = false): StorageCheck
    {
        return $this->files->check($fresh);
    }

    /**
     * The shop manager says whose a folder the shop no longer knows as its own is (PrivateFiles::answer()).
     *
     * @throws CatalogRuleViolation when the answer does not fit, such as adopting a folder that is gone
     */
    public function answerStorage(string $answer): StorageCheck
    {
        try {
            return $this->files->answer($answer);
        } catch (\DomainException $e) {
            throw new CatalogRuleViolation($e->getMessage(), 'orillacart_download_storage_answer', $e);
        }
    }

    private function product(int $id): Product
    {
        return $this->products->find($id) ?? throw new ProductNotFound($id);
    }
}
