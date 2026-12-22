<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * Saves several changes together: the shop's, made through the registry's services, and the add-on's own, made
 * through its Database. Since version 42.
 *
 *     $shop->transactions()->run(static function () use ($shop, $db, $order): void {
 *         $db->insert('appointments', ['order_id' => $order]);
 *         $shop->orders()->mark($order, 'acme_booked');
 *     });
 */
interface Transactions
{
    /**
     * Runs the work in one transaction: all it changed is saved when it returns, or nothing when it throws, and what
     * it threw goes on to the caller: so throwing on purpose undoes it, as a trial run does, and the shop forgets
     * what it read within the outermost one. Inside another transaction it joins that one: a
     * throw caught in between undoes this part alone, and the outer one saves or drops the rest.
     *
     * Nothing leaves the shop inside: no request to another server, no mail but through the shop, no file. Do that
     * after run() returns, or in a background job; placing an order asks couriers and tax services, so it is done apart
     * too. Keep it short, since other work waits for the rows it changed. The
     * work may be refused with an exception when others changed the same rows: nothing is saved then, and it can be
     * asked for again.
     *
     * @template T
     *
     * @param \Closure(): T $work
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public function run(\Closure $work): mixed;

    /**
     * Runs the work once the outermost transaction open now is saved, and never when it is dropped; at once when none is
     * open. For what may leave the shop only then, such as a request to another server. What it throws is logged: what
     * was saved stands.
     *
     * @param \Closure(): void $work
     */
    public function onceSaved(\Closure $work): void;

    /**
     * Runs the work once the outermost transaction open now ends, saved or dropped; at once when none is open. For what
     * is kept whatever becomes of the rest, such as a failure counted. What it throws is logged.
     *
     * @param \Closure(): void $work
     */
    public function afterwards(\Closure $work): void;
}
