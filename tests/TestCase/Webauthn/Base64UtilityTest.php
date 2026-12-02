<?php
declare(strict_types=1);

/**
 * Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 * @license MIT License (https://www.opensource.org/licenses/mit-license.php)
 */

namespace CakeDC\Api\Test\TestCase\Webauthn;

use Cake\TestSuite\TestCase;
use CakeDC\Api\Webauthn\Base64Utility;
use InvalidArgumentException;
use ParagonIE\ConstantTime\Base64UrlSafe;
use PHPUnit\Framework\Attributes\DataProvider;

class Base64UtilityTest extends TestCase
{
    /**
     * Test methods basicEncode and basicDecode
     *
     * @param string $originalText
     * @return void
     */
    #[DataProvider('dataProviderBasicEncodeDecodeText')]
    public function testBasicEncodeDecode(string $originalText): void
    {
        $encoded = Base64Utility::basicEncode($originalText);
        $this->assertNotEmpty($encoded);
        $this->assertStringEndsNotWith('=', $encoded);
        $decoded = Base64Utility::basicDecode($encoded);
        $this->assertSame($originalText, $decoded);
    }

    /**
     * @return \string[][]
     */
    public static function dataProviderBasicEncodeDecodeText(): array
    {
        return [
            ['00000000-0000-0000-0000-000000000002'],
            ['$2y$10$Nvu7ipP.z8tiIl75OdUvt.86vuG6iKMoHIOc7O7mboFI85hSyTEde'],
            ['First Name'],
        ];
    }

    /**
     * Test method complyEncodedNoPadding
     *
     * @param string $encodedTextWithPadding
     * @param string $originalText
     * @return void
     */
    #[DataProvider('dataProviderComplyEncodedNoPadding')]
    public function testComplyEncodedNoPadding(string $encodedTextWithPadding, string $originalText): void
    {
        $encoded = Base64Utility::complyEncodedNoPadding($encodedTextWithPadding);
        $this->assertNotEmpty($encoded);
        $this->assertStringEndsNotWith('=', $encoded);
        $decoded = Base64UrlSafe::decodeNoPadding($encoded);
        $this->assertSame($originalText, $decoded);
    }

    /**
     * @return \string[][]
     */
    public static function dataProviderComplyEncodedNoPadding(): array
    {
        return [
            ['JDJ5JDEwJE52dTdpcFAuejh0aUlsNzVPZFV2dC44NnZ1RzZpS01vSElPYzdPN21ib0ZJODU=', '$2y$10$Nvu7ipP.z8tiIl75OdUvt.86vuG6iKMoHIOc7O7mboFI85'],
            ['MDAwMDAwMDAwMDM=', '00000000003'],
            //does not end with =
            ['MDAwMDAwMDAtMDAwMC0wMDAwLTAwMDAtMDAwMDAwMDAwMDAz', '00000000-0000-0000-0000-000000000003'],
            //end with ==
            ['Rmlyc3QgTmFtZQ==', 'First Name'],
        ];
    }

    /**
     * basicEncode keeps the padding on request and uses the URL safe alphabet.
     *
     * @return void
     */
    public function testBasicEncodeWithPadding(): void
    {
        $this->assertSame('Rmlyc3QgTmFtZQ==', Base64Utility::basicEncode('First Name', true));
        $this->assertSame('Rmlyc3QgTmFtZQ', Base64Utility::basicEncode('First Name'));
        $this->assertSame('-_8', Base64Utility::basicEncode("\xfb\xff"));
        $this->assertSame("\xfb\xff", Base64Utility::basicDecode('-_8'));
    }

    /**
     * basicDecode rejects data outside the base64 alphabet.
     *
     * @return void
     */
    public function testBasicDecodeInvalidData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid data provided');
        Base64Utility::basicDecode('not base64!');
    }

    /**
     * complyEncodedNoPadding rejects invalid input as well.
     *
     * @return void
     */
    public function testComplyEncodedNoPaddingInvalidData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Base64Utility::complyEncodedNoPadding('*invalid*');
    }
}
