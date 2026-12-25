<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCartExtensions\Packages\Application\Captures;
use OrillaCartExtensions\Packages\Application\Dto\PreviewExtension;
use OrillaCartExtensions\Packages\Application\Dto\RunFunction;
use OrillaCartExtensions\Packages\Application\FrameErrors;
use OrillaCartExtensions\Packages\Application\PackagePreview;
use OrillaCartExtensions\Packages\Application\PackageRecordings;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PackageTests;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Dto\Example;

/** An extension run by whoever writes it: its tests, its console, a preview of its screens, its runs and their recordings. */
final readonly class PackageRunRoutes
{
    private const string ID = Input::ID;

    private const array TEST = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'files' => self::FILES,
            'debug' => ['description' => 'A test to record for the debugger, by its name. 1 to 200 characters.', 'type' => ['string', 'null'], 'minLength' => 1, 'maxLength' => 200],
        ],
        'required' => ['id'],
        'additionalProperties' => false,
    ];
    private const array DEBUG = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'test' => ['description' => 'The test to run with a recording, by its name. 1 to 200 characters.', 'type' => ['string', 'null'], 'minLength' => 1, 'maxLength' => 200],
            'recording' => ['description' => 'A recording to open instead, by its id. More than 0.', 'type' => ['integer', 'null'], 'exclusiveMinimum' => 0],
            'files' => self::FILES,
        ],
        'required' => ['id'],
        'additionalProperties' => false,
    ];
    private const array RUN = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'function' => ['type' => 'string', 'pattern' => '^[A-Za-z_][A-Za-z0-9_]*$'],
            'arguments' => ['type' => 'array'],
            'debug' => ['description' => 'Records the run for its debugger: the answer has its recording.', 'type' => 'boolean', 'default' => false],
        ],
        'required' => ['id', 'function'],
        'additionalProperties' => false,
    ];
    private const array RUNS = [
        'type' => 'object',
        'properties' => ['id' => Input::ID_RULE, 'limit' => ['type' => 'integer', 'minimum' => 1, 'default' => 50]],
        'required' => ['id'],
        'additionalProperties' => false,
    ];
    private const array FRAME_ERROR = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'message' => ['description' => 'What the browser said. 1 to 500 characters.', 'type' => 'string', 'minLength' => 1, 'maxLength' => 500],
            'place' => ['description' => 'The script and its line: "gifts/gift.js:12". At most 100 characters.', 'type' => 'string', 'pattern' => '^[A-Za-z0-9_./-]{0,90}(:[0-9]{1,7})?$', 'default' => ''],
        ],
        'required' => ['id', 'message'],
        'additionalProperties' => false,
    ];
    private const array CAPTURE = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'what' => ['description' => 'Only the handlers whose name starts so: "cart_rule age", "on order_paid"; every one when left out. At most 120 characters.', 'type' => ['string', 'null'], 'maxLength' => 120],
            'runs' => ['description' => 'How many runs to record. 1 to 20.', 'type' => 'integer', 'minimum' => 1, 'maximum' => Captures::MOST_RUNS, 'default' => 5],
            'minutes' => ['description' => 'For how long, in minutes, at most. 1 to 60.', 'type' => 'integer', 'minimum' => 1, 'maximum' => Captures::MOST_MINUTES, 'default' => 15],
        ],
        'required' => ['id'],
        'additionalProperties' => false,
    ];
    private const array PREVIEW = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'kind' => ['description' => 'One of site_block, product_block, page, admin_page, route, slot, email_part.', 'type' => 'string', 'enum' => ['site_block', 'product_block', 'page', 'admin_page', 'route', 'slot', 'email_part']],
            'name' => ['description' => 'As the script declares it: a block\'s or an email part\'s id, a page\'s or a route\'s path ("/tickets"), a slot\'s name ("account_after"); a route is a GET route, "/path" or "GET /path". Not empty. At most 200 characters.', 'type' => 'string', 'minLength' => 1, 'maxLength' => 200],
            'example' => ['description' => 'One of the extension\'s examples, by name ("two-parcels" for examples/two-parcels.json): its settings, time, and answers of the shop and of other services. Without it the settings are empty and no request has an answer.', 'type' => ['string', 'null'], 'maxLength' => 200],
            'settings' => ['description' => 'A block\'s settings; what the example gives the view when left out.', 'type' => ['object', 'array', 'null']],
            'query' => ['description' => 'The query string a page or a route would get.', 'type' => ['object', 'array', 'null']],
            'arguments' => ['description' => 'What the shop would hand a slot, or an email part: [{ "kind": "order_confirmation", "order": 1007 }].', 'type' => ['array', 'null']],
            'product' => ['description' => 'For a product_block, the id of the product mockup it shows, as shop.catalog.list gives it in a test; the first when left out. More than 0.', 'type' => ['integer', 'null'], 'exclusiveMinimum' => 0],
        ],
        'required' => ['id', 'kind', 'name'],
        'additionalProperties' => false,
    ];
    /** Files laid over the saved ones. */
    private const array FILES = ['description' => 'By path, laid over the saved files: a path sent stands in for the saved one or is added, null removes one, the others stay.', 'type' => ['object', 'array', 'null'], 'additionalProperties' => ['type' => ['string', 'null']]];

    public function __construct(
        private PackageService $packages,
        private PackageTests $tests,
        private PackageRecordings $recordings,
        private PackagePreview $preview,
        private Answers $answers,
        private FrameErrors $frameErrors,
    ) {}

    #[Route('POST', '/extensions/{id}/test', Access::Extensions, patterns: ['id' => self::ID], keys: true, changes: false)]
    #[Tool('extensions_test', 'Test package', 'Runs an extension\'s own tests, over its saved files or with `files` sent in the request laid over them (a path sent stands in for the saved one or is added, null removes one, the others stay); answers each test\'s outcome, message and place, the requests it made and the jobs it pushed. Changes nothing: what a test writes is rolled back, and with a read-only key every function that writes refuses. With `debug`, a test\'s name, that test is recorded for the debugger and its result has the recording.', self::TEST)]
    public function test(Request $request): Answer
    {
        $input = $this->answers->input($request, self::TEST);

        return $this->answers->ok(fn(): mixed => ['tests' => $this->tests->run($request->params['id'], $input->optionalTexts('files'), $input->optionalText('debug'))]);
    }

    #[Route('POST', '/extensions/{id}/debug', Access::Extensions, patterns: ['id' => self::ID], keys: true, changes: false)]
    #[Tool('extensions_debug', 'Debug package', 'Debugs an extension: runs one of its tests (`test`, by name, over the saved files or with `files` sent laid over them: a path sent stands in for the saved one or is added, null removes one) with a recording, or opens a recording (`recording`, by id, from a debugged run or a live capture), and answers where it ended and how it got there: the outcome and message, the place and the stack, the variables at the last line, the last steps by file and line, and the calls to the shop with their answers. Changes nothing: a test\'s writes are rolled back.', self::DEBUG)]
    public function debug(Request $request): Answer
    {
        $input = $this->answers->input($request, self::DEBUG);

        return $this->answers->ok(fn(): mixed => $this->recordings->debug($request->params['id'], $input->optionalText('test'), $input->optionalNumber('recording'), $input->optionalTexts('files')));
    }

    #[Route('POST', '/extensions/{id}/run', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_run_function', 'Run package function', 'The console: runs one top-level function of an extension with the given arguments; an enabled one runs the files it was enabled with and its granted permissions, a draft or a disabled one its saved files with nothing granted. Answers what it returned or how it failed, and what the run used. A function run with arguments of the caller\'s choosing may mail customers, place orders or send their data to the extension\'s hosts, so the assistant asks whenever the owner wants to be asked about any risk.', self::RUN, risk: AssistantTool::CODE)]
    public function run(Request $request): Answer
    {
        $input = $this->answers->input($request, self::RUN);

        return $this->answers->ok(fn(): mixed => $this->packages->run($request->params['id'], new RunFunction($input->text('function'), array_values($input->list('arguments')), $input->flag('debug'))));
    }

    #[Route('GET', '/extensions/{id}/runs', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_list_runs', 'List package runs', 'The latest runs of an extension\'s handlers and console functions, newest first: what ran, how it ended, its message and the budget it used.', self::RUNS)]
    public function runs(Request $request): Answer
    {
        $limit = $request->query['limit'] ?? 50;

        return $this->answers->ok(fn(): mixed => ['runs' => $this->packages->runs($request->params['id'], is_numeric($limit) ? (int) $limit : 50)]);
    }

    /** From a visitor's browser: what it says is kept to be read, and whether it was kept is told nobody. */
    #[Route('POST', '/extensions/{id}/frame-errors', Access::Anyone, limit: 20, patterns: ['id' => self::ID], changes: false)]
    public function frameError(Request $request): Answer
    {
        $input = $this->answers->input($request, self::FRAME_ERROR);

        return $this->answers->ok(function () use ($request, $input): void {
            $this->frameErrors->report($request->params['id'], $input->text('message'), $input->text('place'));
        });
    }

    #[Route('POST', '/extensions/{id}/capture', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_capture_runs', 'Capture package runs', 'Records the extension\'s next runs as the shop makes them, for its debugger: `runs` of them (at most 20) within `minutes` (at most 60), only the handlers whose name starts with `what` when given (`cart_rule age`, `on order_paid`). The recordings hold what those runs saw, customers\' data among it, and are kept a day.', self::CAPTURE, risk: AssistantTool::CUSTOMERS)]
    public function capture(Request $request): Answer
    {
        $input = $this->answers->input($request, self::CAPTURE);
        $what = trim($input->optionalText('what') ?? '');

        return $this->answers->ok(fn(): mixed => ['capture' => $this->recordings->capture($request->params['id'], $what === '' ? null : $what, $input->number('runs'), $input->number('minutes'))]);
    }

    #[Route('DELETE', '/extensions/{id}/capture', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_stop_capture', 'Stop package capture', 'Ends a live capture of the extension\'s runs before its runs or minutes are used up.', unasked: 'a debugger\'s capture of an extension\'s runs ended early')]
    public function stopCapture(Request $request): Answer
    {
        return $this->answers->ok(function () use ($request): array {
            $this->recordings->stopCapture($request->params['id']);

            return ['capture' => null];
        });
    }

    #[Route('GET', '/extensions/{id}/recordings', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_list_recordings', 'List package recordings', 'The recordings an extension\'s runs left for its debugger, newest first (kept a day), and the live capture armed for it, if any.')]
    public function recordings(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->recordings->list($request->params['id']));
    }

    /**
     * One recording of an extension's run, whole: the files it ran, every step with its line and variables, the calls to
     * the shop with their answers, and where it failed. It is for a debugger to step through, so neither the assistant,
     * which reads one summed up with extensions_debug, nor an API key may read it.
     */
    #[Route('GET', '/extensions/{id}/recordings/{recording}', Access::Extensions, patterns: ['id' => self::ID, 'recording' => '\d+'])]
    public function recording(Request $request): Answer
    {
        $recording = $this->answers->number($request, 'recording');

        return $this->answers->ok(fn(): mixed => $this->recordings->show($request->params['id'], $recording));
    }

    #[Route('DELETE', '/extensions/{id}/recordings/{recording}', Access::Extensions, patterns: ['id' => self::ID, 'recording' => '\d+'], keys: true)]
    #[Tool('extensions_delete_recording', 'Delete package recording', 'Removes one recording of an extension\'s run before its day is out.', unasked: 'a debugger\'s recording removed, which would go within a day anyway')]
    public function deleteRecording(Request $request): Answer
    {
        $recording = $this->answers->number($request, 'recording');

        return $this->answers->ok(function () use ($request, $recording): array {
            $this->recordings->delete($request->params['id'], $recording);

            return ['deleted' => true];
        });
    }

    #[Route('POST', '/extensions/{id}/preview', Access::Extensions, patterns: ['id' => self::ID], keys: true, changes: false)]
    #[Tool('extensions_preview', 'Preview package', 'Draws one of an extension\'s views (a block, a page, an admin page, a GET route, a slot, an email part) as the shop would, from its saved files, enabled or not, and answers the HTML with the handler\'s data: for checking what it shows without a browser. It runs as a test does, on made-up data alone: nothing of the shop\'s, but product mockups in the catalogue and what an `example` of the extension\'s gives. Answers also the requests it made, the example\'s answers nobody asked for (`unused`), what it would have changed (`effects`), the version drawn, and whether customers have these files now (`live`). Changes nothing.', self::PREVIEW)]
    public function preview(Request $request): Answer
    {
        return $this->previewed($request, $this->preview->render(...));
    }

    /** What of an extension can be previewed, for the admin's Preview. */
    #[Route('GET', '/extensions/{id}/views', Access::ViewExtensions, patterns: ['id' => self::ID], keys: true)]
    public function views(Request $request): Answer
    {
        return $this->answers->ok(fn(): mixed => $this->preview->views($request->params['id']));
    }

    /** A preview with the document of the sandboxed frame the admin shows it in. */
    #[Route('POST', '/extensions/{id}/preview-page', Access::Extensions, patterns: ['id' => self::ID], changes: false)]
    public function previewPage(Request $request): Answer
    {
        return $this->previewed($request, $this->preview->page(...));
    }

    /** @param \Closure(string, PreviewExtension): object $draw */
    private function previewed(Request $request, \Closure $draw): Answer
    {
        $input = $this->answers->input($request, self::PREVIEW);
        $kind = $input->text('kind');
        $takes = Example::VIEWS[$kind];
        $refused = array_find(['settings', 'query', 'arguments', 'product'], static fn(string $one): bool => $input->has($one) && $one !== $takes && ($one !== 'product' || $kind !== 'product_block'));

        return $this->answers->ok(function () use ($request, $input, $kind, $takes, $refused, $draw): mixed {
            if ($refused !== null) {
                throw new PackageRuleViolation('A %1$s is given %2$s, not %3$s.', 'orillacart_extension_view_takes', values: [$kind, $takes, $refused]);
            }

            return $draw($request->params['id'], new PreviewExtension($kind, $input->text('name'), match (true) {
                !$input->has($takes) => null,
                $takes === 'arguments' => $input->list($takes),
                default => $input->map($takes),
            }, $input->optionalText('example'), $input->optionalNumber('product')));
        });
    }
}
