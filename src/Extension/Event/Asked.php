<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * On a public method of a class given to Registry::add(): the shop asks it before a change, and makes the change only
 * when every add-on asked lets it. The method takes the question's value (Question) and returns null for yes, or why
 * not for whoever asked for the change to read: plain text, translated, up to 300 characters. Its return type is ?string. One that
 * throws counts as a no.
 *
 * It is asked inside the change, whose rows stay locked until it answers: answer from what the add-on keeps, and call no
 * other service. Since version 42.
 *
 *     #[Asked(Question::DeleteOrder)]
 *     public function mayDelete(int $order): ?string
 *     {
 *         return $this->hasAppointment($order) ? __('An appointment was booked with this order.', 'bookings') : null;
 *     }
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class Asked
{
    public function __construct(public Question $question) {}
}
