<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * A post of the site whose text the shop may give to anyone: in an email, on a page of its own, to a reader who is
 * not signed in. WordPress keeps a post with a password, a private one and one not yet published from its visitors;
 * the shop, reading the post past WordPress's own pages, keeps them back too. Asked wherever the shop reads a post's
 * text to show or send it, and where the owner chooses a page buyers are to read.
 */
final class ReadablePage
{
    /** The states of a post the owner still works on, which publishing opens to everyone. */
    private const array NOT_YET = ['draft', 'pending', 'future'];

    /** Whether anyone may read it as it is now: published, and asking for no password. */
    public static function is(mixed $post): bool
    {
        return $post instanceof \WP_Post && $post->post_status === 'publish' && $post->post_password === '';
    }

    /** Whether anyone may read it now or once it is published: not private, not in the bin, asking for no password. */
    public static function canBe(mixed $post): bool
    {
        return self::is($post) || ($post instanceof \WP_Post && \in_array($post->post_status, self::NOT_YET, true) && $post->post_password === '');
    }
}
