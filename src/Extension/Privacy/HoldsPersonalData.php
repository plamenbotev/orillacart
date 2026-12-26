<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/**
 * What an add-on keeps of people joins the shop's answer to a privacy request (Tools › Export and Erase Personal Data):
 * its own tables, options and files, whatever they are found by. The shop's own records are the shop's to give out and
 * erase. Registered with Registry::personalData(). Since version 42.
 *
 * The shop looks for nobody in what an add-on keeps: it erases the records and fields that the add-on's store declares
 * as a customer's or an order's, and everything else is erased here or not at all.
 *
 * What throws is told to whoever handles the request, which then is not done: an export is not made without the
 * add-on's part, and an erasure saves nothing until it is asked for again and succeeds. There is no way to say no to
 * an erasure; what the law makes the add-on keep, it keeps without the person's details.
 */
interface HoldsPersonalData
{
    /** Unique in the shop: lowercase letters, digits and underscores, up to 40. The person handling a request reads it when it fails. */
    public function id(): string;

    /**
     * Everything the add-on keeps of the person.
     *
     * @param int|null  $customerId their account, when they have one
     * @param list<int> $orders     the numbers of all their orders
     *
     * @return list<PersonalRecord>
     */
    public function export(string $email, ?int $customerId, array $orders): array;

    /**
     * Forgets what is kept of the person by their email or account: a privacy request erases them, or their account is
     * about to be deleted. Runs in the shop's transaction, with the shop's own erasure: write through Data\Database, and
     * send nothing: what a service elsewhere keeps is asked for before that (ErasesFirst). Waiting and failed jobs that were given something of them are taken back here too
     * (Background\Jobs::forget). May be called again for the same person.
     */
    public function erasePerson(string $email, ?int $customerId): void;

    /**
     * Forgets what is kept of the customer with one order: called for each of a person's orders, and alone when the
     * shop takes the customer out of one order. In the shop's transaction, as erasePerson().
     *
     * @param string $email the one the order had. The buyer typed it: it may be somebody else's, so forget nothing
     *                      that is found by it alone; the request's own comes through erasePerson()
     */
    public function eraseOrder(int $order, string $email): void;
}
