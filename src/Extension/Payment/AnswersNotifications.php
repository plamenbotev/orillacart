<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Payment;

/**
 * A gateway whose provider takes a notification for received only when the shop answers it with a text of the
 * provider's, such as "OK" (API 58). The shop sends it, as plain text, once the notification was acted on or
 * rightly left alone; one refused or not confirmed is answered with an error, as any gateway's is.
 */
interface AnswersNotifications extends HandlesNotifications
{
    /** One line of 1 to 200 printable ASCII characters; null for the shop's usual answer. */
    public function notificationAnswer(): ?string;
}
