<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Notifications;

use OrillaCart\Extension\Data\ShopRecord;

/**
 * Something an add-on says in the shop's emails, such as the points an order earned: the owner puts it in an email,
 * where they want it, beside the parts the shop draws (Shop → Settings → Emails). Since version 46.
 *
 *     $registry->emailPart(new class implements EmailPart { … });
 *
 * It answers pieces of an email and no HTML: the shop writes them as it writes its own, in the owner's look, for every
 * mail program. An email never waits on it or fails for it: a part that throws, or answers what an email cannot hold,
 * is left out and logged.
 */
interface EmailPart
{
    /** Lowercase letters, digits and underscores, up to 40, starting with the add-on's own prefix: "loyalty_points". */
    public function id(): string;

    /** What the owner picks it by: "Loyalty points". */
    public function title(): string;

    /** What it shows, in a sentence. */
    public function description(): string;

    /** The add-on's name, shown beside the title. */
    public function addOn(): string;

    /**
     * What it is about: an email about any of these offers it, and it is told only these.
     *
     * @return list<ShopRecord>
     */
    public function about(): array;

    /**
     * Its pieces for the email, in the language of the moment; none for nothing to say. Each is a map with its type:
     *
     * - `heading` and `text`: `text`, with <strong>, <em>, <u>, <s>, <br> and links, all else taken out: escape what a
     *   person typed; `align` (left, center, right), `color` and `background` ("#rrggbb"); a heading's `level` 1 or 2, a
     *   text's `size` small, normal, large or huge.
     * - `list`: `items`, each as a text; `numbered`.
     * - `button`: `text`, plain; `url`; `link` true for a plain link; `align`.
     * - `picture`: `image`, its id in the media library, or `src`, its address; `alt`; `width` up to 600; `align`; `url`.
     * - `columns`: two or three lists of pieces; `widths` equal, wide_first or wide_last.
     * - `line`; `space` with its `height`.
     *
     * Links and pictures are of the shop's own site or of sites(). Only read: it runs for each email sent, and for each
     * preview the owner looks at.
     *
     * @return list<array<string, mixed>> up to 30
     */
    public function pieces(ShownEmail $email): array;

    /**
     * The other sites its links and pictures may go to, by host: "track.example.com".
     *
     * @return list<string>
     */
    public function sites(): array;
}
