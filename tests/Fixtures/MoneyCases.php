<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

/**
 * What an amount answers: the same for the shop's Money and for the script language's, which are two types that must
 * reckon alike (design 84, PLAN 1305). MoneyTest and ScriptMoneyTest run every case, each on its own type.
 */
final class MoneyCases
{
    /** @return iterable<string, array{string, string, string|int, string}> what is asked, of which amount, with what, and the answer or the code of the refusal */
    public static function all(): iterable
    {
        foreach ([
            ['of', '20', '', '20'],
            ['of', '8.5000', '', '8.5'],
            ['of', '-0.5', '', '-0.5'],
            ['of', '-0', '', '0'],
            ['of', '007', '', '7'],
            ['of', "5\n", '', '5'],
            ['of', '99999999999.9999', '', '99999999999.9999'],
            ['of', '', '', 'orillacart_invalid_amount'],
            ['of', '1,5', '', 'orillacart_invalid_amount'],
            ['of', '0.12345', '', 'orillacart_invalid_amount'],
            ['of', '123456789012', '', 'orillacart_invalid_amount'],
            ['of', '+1', '', 'orillacart_invalid_amount'],
            ['of', '1e3', '', 'orillacart_invalid_amount'],
            ['of', ' 1', '', 'orillacart_invalid_amount'],
            ['of', "1\n\n", '', 'orillacart_invalid_amount'],
            ['of', '1.', '', 'orillacart_invalid_amount'],
            ['of', '.5', '', 'orillacart_invalid_amount'],
            ['of', 'ten', '', 'orillacart_invalid_amount'],
            ['add', '0.1', '0.2', '0.3'],
            ['add', '5', '-8', '-3'],
            ['add', '99999999999.9998', '0.0001', '99999999999.9999'],
            ['add', '99999999999.9999', '0.0001', 'orillacart_amount_too_large'],
            ['subtract', '2', '0.75', '1.25'],
            ['subtract', '-99999999999.9999', '1', 'orillacart_amount_too_large'],
            ['times', '2.5', 3, '7.5'],
            ['times', '-2.5', 0, '0'],
            ['times', '50000000000', 2, 'orillacart_amount_too_large'],
            ['times', '1', \PHP_INT_MAX, 'orillacart_amount_too_large'],
            ['rounded', '0.435', 2, '0.44'],
            ['rounded', '-0.435', 2, '-0.44'],
            ['rounded', '0.4349', 2, '0.43'],
            ['rounded', '2.5', 0, '3'],
            ['rounded', '-2.4999', 0, '-2'],
            ['rounded', '1.2345', 4, '1.2345'],
            ['rounded', '99999999999.9999', 2, 'orillacart_amount_too_large'],
            ['format', '8.5', 2, '8.50'],
            ['format', '8.5', 0, '9'],
            ['format', '100', 0, '100'],
            ['format', '-1.25', 4, '-1.2500'],
            ['format', '-0.001', 2, '0.00'],
            ['format', '99999999999.99', 2, '99999999999.99'],
            ['toFixed', '19.9', '', '19.9000'],
            ['toFixed', '-0.0001', '', '-0.0001'],
            ['compare', '2', '1.9999', '1'],
            ['compare', '2', '2.0000', '0'],
            ['compare', '-2', '1', '-1'],
        ] as $case) {
            yield $case[0] . ' ' . json_encode([$case[1], $case[2]]) => $case;
        }
    }
}
