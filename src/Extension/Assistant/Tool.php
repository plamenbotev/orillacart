<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Assistant;

/**
 * Beside a staff route's #[Route] (Rest\Route): the shop's AI assistant may call it too, as one of its tools. A route
 * without it is not the assistant's. The shop offers the tool to who may call the route, lists it for the owner under
 * the add-on's name (the first part of the route's path: "bookings" is Bookings), and asks for the owner's yes first
 * when its risk is one they want to be asked about. Since version 42.
 *
 *     #[Route('DELETE', '/bookings/appointments/{id}', 'bookings_manage')]
 *     #[Tool('bookings_cancel', 'Cancel an appointment', 'Cancels an appointment and emails the customer.', risk: AssistantTool::CUSTOMERS, describe: 'sayCancel')]
 *     public function cancel(Request $request): void { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Tool
{
    /**
     * @param string $name        as AssistantTool::name(): it begins with the add-on's name, "bookings_"
     * @param string $title       short: "Cancel an appointment"
     * @param string $description what it does and what it changes, for the model: the first thing it reads
     * @param array<string, mixed>|null $input the arguments as a JSON Schema of an object (AssistantTool::inputSchema()):
     *                            those of the path's {names} go into the path, the rest are the query of a GET and the
     *                            body of any other. Null: the path's alone
     * @param string|null $risk   one of AssistantTool's (MONEY, DELETING, CODE…). Null: DELETING for a DELETE, CHANGES for
     *                            any other route that changes something
     * @param string|null $unasked why what it changes needs no yes of the owner's; it then has no risk
     * @param \Closure|string|null $describe says in a sentence what a call would do, for the owner who is asked: a
     *                            public method of the class by its name, or a closure for Registry::route(). It is given
     *                            the arguments, an array as the model sent it, and returns plain text; where the call
     *                            would be refused whatever the owner says it throws ToolRefused, and nobody is asked
     *                            (since version 47)
     * @param bool        $file   whether a file goes with the call: the assistant sends its name and contents, or an
     *                            address, and the route finds it as the form's field "file" (Rest\Request::$files)
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public ?array $input = null,
        public ?string $risk = null,
        public ?string $unasked = null,
        public \Closure|string|null $describe = null,
        public bool $file = false,
    ) {}
}
