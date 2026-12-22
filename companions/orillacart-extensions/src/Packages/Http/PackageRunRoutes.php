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
use OrillaCartExtensions\Packages\Application\PackagePreview;
use OrillaCartExtensions\Packages\Application\PackageRecordings;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PackageTests;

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
            'kind' => ['description' => 'One of page, admin_page, slot, route.', 'type' => 'string', 'enum' => [PreviewExtension::PAGE, PreviewExtension::ADMIN_PAGE, PreviewExtension::SLOT, PreviewExtension::ROUTE]],
            'name' => ['description' => 'The page\'s or route\'s path ("/tickets"), or the slot\'s name ("account_after"); a route is a GET route, "/path" or "GET /path". Not empty. At most 200 characters.', 'type' => 'string', 'minLength' => 1, 'maxLength' => 200],
            'query' => ['description' => 'The query string a page or route would get.', 'type' => ['object', 'array']],
            'arguments' => ['description' => 'What the storefront would pass a slot: [section, customer] for account_after.', 'type' => 'array'],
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

    #[Route('POST', '/extensions/{id}/preview', Access::Extensions, patterns: ['id' => self::ID], keys: true)]
    #[Tool('extensions_preview', 'Preview package', 'Renders one of an enabled extension\'s views as the shop would show it (a page, an admin page, a slot, or a GET route) and answers the HTML with the handler\'s data: for seeing a screen without a browser. The handler runs as a manager opening it would, but only reading: a handler that would change the shop, send mail, call out or push a job is refused, and a route that is not GET is called as its own tool.', self::PREVIEW, unasked: 'one of an extension\'s views rendered, as a manager opening it would; what it runs only reads, so it changes nothing')]
    public function preview(Request $request): Answer
    {
        $input = $this->answers->input($request, self::PREVIEW);

        return $this->answers->ok(fn(): mixed => $this->preview->render($request->params['id'], new PreviewExtension($input->text('kind'), $input->text('name'), $input->map('query'), array_values($input->list('arguments')))));
    }
}
