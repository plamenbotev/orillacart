<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Rest;

/** An answer of the REST API whose body is sent as it is, a file or a plain text, where WordPress writes JSON (RestRouteRegistrar). */
final class SentAsIs extends \WP_REST_Response {}
