<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * Whose request a run answers (HourlyQuota): a visitor's or a customer's, who spend only a share of what an extension
 * may do in an hour, or the shop's own work.
 */
interface WhoAsks
{
    /**
     * @return string|null a key of their own for a visitor or a customer (Limits::visitor()); null for the shop's staff,
     *                     a background job, the command line or a scheduled task
     */
    public function visitor(): ?string;
}
