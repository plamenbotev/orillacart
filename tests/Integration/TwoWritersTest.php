<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

/**
 * Design 79, PLAN 1070: two writers of one record at once, each in a process of its own (AtOnce). Each reads the
 * record, then saves its change. Before, the second save wrote over the first from what it had read, which undid
 * the first without a word (a coupon's count of uses, say, put back by an edit read before an order took one).
 * Now the record's version is checked and counted up by every save: a save made from a copy the other changed
 * meanwhile is refused (409, "it was changed meanwhile: look again") or, where the work is run again, tried again
 * on the record as it is. Never are both saved from the same copy.
 */
final class TwoWritersTest extends RestTestCase
{
    private ?int $coupon = null;

    protected function tearDown(): void
    {
        if ($this->coupon !== null) {
            $wpdb = $this->db();
            $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_coupons', $this->coupon));
        }
        parent::tearDown();
    }

    public function testTwoEditsOfOneRecordAtOnceAreNeverBothSavedFromOneCopy(): void
    {
        $admin = $this->actAs('administrator');
        $made = $this->request('POST', '/coupons', ['code' => 'TWOWRITERS', 'kind' => 'percent', 'amount' => '10', 'description' => 'Before'], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $id = $this->data($made)['id'] ?? null;
        self::assertIsInt($id);
        $this->coupon = $id;
        wp_set_current_user(0);
        $edit = static fn(string $description): array => AtOnce::request('PUT', "/coupons/{$id}", ['code' => 'TWOWRITERS', 'kind' => 'percent', 'amount' => '10', 'description' => $description], user: $admin);

        $answers = AtOnce::together($edit('First'), $edit('Second'), $edit('Third'));

        $statuses = array_column($answers, 'status');
        $told = (string) wp_json_encode($answers);
        self::assertSame([], array_values(array_diff($statuses, [200, 409])), 'each is saved, or refused as changed meanwhile: ' . $told);
        foreach ($answers as $answer) {
            if ($answer['status'] === 409) {
                self::assertSame('orillacart_changed_meanwhile', \is_array($answer['data']) ? ($answer['data']['code'] ?? null) : null, $told);
            }
        }
        $saved = \count(array_keys($statuses, 200, true));
        self::assertGreaterThanOrEqual(1, $saved, $told);
        $wpdb = $this->db();
        self::assertSame(
            (string) (1 + $saved),
            $wpdb->get_var((string) $wpdb->prepare('SELECT version FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_coupons', $id)),
            'each save moved the version once, from the copy it read: none was written over another from one copy',
        );
    }

    private function db(): \wpdb
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb;
    }
}
