<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Packages\Http\Input;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Shared\Domain\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The extensions' routes hold what they are sent to their tools' schemas, with the words the shop's own forms use (PLAN 1305). */
final class ExtensionRoutesInputTest extends TestCase
{
    private const array SCHEMA = [
        'type' => 'object',
        'properties' => [
            'id' => Input::ID_RULE,
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5],
            'function' => ['type' => 'string', 'pattern' => '^[a-z]*$'],
            'what' => ['type' => ['string', 'null'], 'maxLength' => 3],
            'debug' => ['type' => ['string', 'null'], 'minLength' => 1],
            'runs' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'default' => 5],
            'recording' => ['type' => ['integer', 'null'], 'exclusiveMinimum' => 0],
            'kind' => ['type' => 'string', 'enum' => ['page', 'slot'], 'default' => 'page'],
            'new' => ['type' => 'boolean', 'default' => false],
            'files' => ['type' => ['object', 'array', 'null'], 'additionalProperties' => ['type' => ['string', 'null']]],
            'grant' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
        'required' => ['id', 'name'],
        'additionalProperties' => false,
    ];

    /** @return iterable<string, array{array<string, mixed>, array<string, string>}> what is sent, and what is said of each field */
    public static function refused(): iterable
    {
        yield 'nothing sent' => [[], ['name' => 'This value should be of type string.']];
        yield 'fields it does not know, told before the rest' => [['x' => 1, 'id' => 'other', 'name' => 5], ['x' => 'This field is not expected.', 'id' => 'This field is not expected.']];
        yield 'kinds, told before the rules' => [['name' => '', 'runs' => '5', 'what' => 5, 'new' => 1], ['what' => 'This value should be of type null|string.', 'runs' => 'This value should be of type int.', 'new' => 'This value should be of type bool.']];
        yield 'a number that is not whole' => [['name' => 'a', 'runs' => 5.0], ['runs' => 'This value should be of type int.']];
        yield 'nothing where something is needed' => [['name' => null, 'runs' => null, 'grant' => null], ['name' => 'This value should be of type string.', 'runs' => 'This value should be of type int.', 'grant' => 'This value should be of type array.']];
        yield 'things in a list and a map' => [['name' => 'a', 'files' => ['a.ocs' => 5, 'b.ocs' => null], 'grant' => ['orders', 5]], ['files[a.ocs]' => 'This value should be of type null|string.', 'grant[1]' => 'This value should be of type string.']];
        yield 'rules' => [
            ['name' => '', 'function' => "a\n", 'what' => 'éééé', 'debug' => '', 'runs' => 21, 'recording' => 0, 'kind' => 'else'],
            [
                'name' => 'This value should not be blank.',
                'function' => 'Letters only.',
                'what' => 'This value is too long. It should have 3 characters or less.',
                'debug' => 'This value is too short. It should have 1 character or more.',
                'runs' => 'This value should be between 1 and 20.',
                'recording' => 'This value should be positive.',
                'kind' => 'The value you selected is not a valid choice.',
            ],
        ];
        yield 'text that is none' => [['name' => "a\xff"], ['name' => 'This value does not match the expected UTF-8 charset.']];
    }

    /**
     * @param array<string, mixed>  $sent
     * @param array<string, string> $said
     */
    #[DataProvider('refused')]
    public function testEveryFieldAtFaultIsToldAtOnce(array $sent, array $said): void
    {
        try {
            $this->input($sent);
            self::fail('It was taken.');
        } catch (Refused $e) {
            self::assertSame([422, 'orillacart_invalid_input', 'Some fields are not valid.'], [$e->status, $e->errorCode, $e->getMessage()]);
            self::assertIsArray($e->details['violations']);
            self::assertEquals($said, array_column($e->details['violations'], 'message', 'field'));
        }
    }

    public function testWhatIsLeftOutIsItsDefaultAndTheNonceOfAFormIsNoField(): void
    {
        $input = $this->input(['name' => 'éèàüö', '_wpnonce' => 'abc', 'files' => ['a.ocs' => null, 'b.ocs' => 'x']]);

        self::assertSame(['éèàüö', 5, null, 'page', false, null, []], [$input->text('name'), $input->number('runs'), $input->optionalText('what'), $input->text('kind'), $input->flag('new'), $input->optionalNumber('recording'), $input->list('grant')]);
        self::assertSame(['a.ocs' => null, 'b.ocs' => 'x'], $input->optionalTexts('files'));
        self::assertNull($this->input(['name' => 'a'])->optionalTexts('files'));
    }

    /** @param array<string, mixed> $body */
    private function input(array $body): Input
    {
        return Input::of(new Request('POST', ['id' => 'greeter'], [], $body, '', [], 1, []), self::SCHEMA, new GettextTranslations(), ['function' => new Text('Letters only.')]);
    }
}
