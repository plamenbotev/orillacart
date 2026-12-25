<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/**
 * A payment gateway, shipping method or mailing list that says whose the settings saved for it are, for an add-on that
 * brings those of others, as OrillaCart Extensions does. The shop keeps the holder beside the settings it
 * saves, and gives them to that one alone: another that comes under the same id finds none, and is off until the owner
 * sets it up. A mailing list (since version 50) gets the sign-ups only while it is the same one's that the owner turned on. A plugin of its own has no need of it. Since version 43.
 */
interface SettingsHolder
{
    /** The same as long as the settings are the same one's: "acme:dpd". Up to 120 characters. */
    public function settingsHolder(): string;
}
