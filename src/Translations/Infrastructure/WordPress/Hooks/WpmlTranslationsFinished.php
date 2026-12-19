<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Infrastructure\WordPress\Hooks;

use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Translations\Application\SyncTranslationPackages;
use OrillaCart\Translations\Infrastructure\WordPress\WpmlStringPackages;

/**
 * WPML's translation management finished or saved a translation job: what it brings back is taken into the
 * shop's translations, in the background. A job of one of the shop's packages takes back that package alone; a
 * job of a post (a product's text, a page) is WordPress's, and takes back nothing (PLAN 1098). A job WPML does not
 * describe, or a package the shop cannot name, takes back every package, a page at a time.
 */
#[AsHook('wpml_pro_translation_completed', method: 'finished', arguments: 3)]
#[AsHook('wpml_translation_job_saved', method: 'finished', arguments: 3)]
final readonly class WpmlTranslationsFinished
{
    public function __construct(private SyncTranslationPackages $sync) {}

    public function finished(mixed $newId = null, mixed $fields = null, mixed $job = null): void
    {
        $prefix = \is_object($job) && isset($job->element_type_prefix) && \is_string($job->element_type_prefix) ? $job->element_type_prefix : null;
        if ($prefix !== null && $prefix !== 'package') {
            return;
        }
        $package = $prefix === null || !\is_object($job) || !isset($job->original_doc_id) || !is_numeric($job->original_doc_id) ? null : WpmlStringPackages::ofPackage((int) $job->original_doc_id);
        if ($package === null) {
            $this->sync->pull();

            return;
        }
        $this->sync->pullOne(...$package);
    }
}
