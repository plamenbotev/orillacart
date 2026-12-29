<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application;

/** A source of personal data that runs add-ons' code, which may ask another server and may fail. */
interface AsksAddOns extends PersonalDataSource {}
