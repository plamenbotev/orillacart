<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

use OrillaCart\Shared\Http\Output\FileResponder;

/**
 * Sends the staff a file that customers gave the shop, from an admin-post.php address that names whose it is and
 * which: only with the right of who may see it and the nonce of its own action, always as an attachment, never
 * shown in the browser, which runs nothing of it.
 */
final class PrivateFile
{
    /**
     * @param string                                                           $action  the admin-post.php action, whose nonce the address carries
     * @param string                                                           $right   who may see the file (Capability)
     * @param string                                                           $refusal for one who may not, translated
     * @param string                                                           $owner   the parameter that says whose the file is
     * @param string                                                           $file    the parameter that says which of theirs
     * @param \Closure(int, int): (array{path: string, name: string, type: string}|null) $find the file by its owner and id; null when it is not the owner's
     */
    public static function send(string $action, string $right, string $refusal, string $owner, string $file, \Closure $find): never
    {
        $nonce = $_GET['_wpnonce'] ?? '';
        if (!current_user_can($right) || !\is_string($nonce) || wp_verify_nonce($nonce, $action) === false) {
            wp_die(esc_html($refusal), esc_html__('File', 'orillacart'), ['response' => 403, 'back_link' => true]);
        }
        $ownerId = $_GET[$owner] ?? '';
        $fileId = $_GET[$file] ?? '';
        $found = \is_string($ownerId) && ctype_digit($ownerId) && \is_string($fileId) && ctype_digit($fileId) ? $find((int) $ownerId, (int) $fileId) : null;
        if ($found === null) {
            wp_die(esc_html__('This file is not here.', 'orillacart'), esc_html__('File', 'orillacart'), ['response' => 404, 'back_link' => true]);
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        nocache_headers();
        foreach (FileResponder::headers($found['name'], $found['type']) as $name => $value) {
            header($name . ': ' . $value);
        }
        header('Content-Length: ' . (string) (int) filesize($found['path']));
        readfile($found['path']);
        exit;
    }
}
