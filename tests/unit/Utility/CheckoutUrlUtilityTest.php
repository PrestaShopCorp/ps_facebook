<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Utility;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\Ps_facebook\Utility\CheckoutUrlUtility;

class CheckoutUrlUtilityTest extends TestCase
{
    /**
     * @dataProvider productsProvider
     */
    public function testParseProducts($value, array $expectedProducts, $expectedHasInvalid)
    {
        $result = CheckoutUrlUtility::parseProducts($value);

        $this->assertSame($expectedProducts, $result['products']);
        $this->assertSame($expectedHasInvalid, $result['hasInvalid']);
    }

    public function productsProvider()
    {
        return [
            'several products' => ['1-1:2,6-0:1', [
                ['idProduct' => 1, 'idProductAttribute' => 1, 'quantity' => 2],
                ['idProduct' => 6, 'idProductAttribute' => 0, 'quantity' => 1],
            ], false],
            'product without combination part' => ['6:3', [
                ['idProduct' => 6, 'idProductAttribute' => 0, 'quantity' => 3],
            ], false],
            'same product twice is added up' => ['1-1:2,1-1:3', [
                ['idProduct' => 1, 'idProductAttribute' => 1, 'quantity' => 5],
            ], false],
            'spaces around items' => [' 1-1:2 , 6-0:1 ', [
                ['idProduct' => 1, 'idProductAttribute' => 1, 'quantity' => 2],
                ['idProduct' => 6, 'idProductAttribute' => 0, 'quantity' => 1],
            ], false],
            'valid product is kept next to broken ones' => ['1-1:2,abc:1,2-9,3-13:0,4-16:-1', [
                ['idProduct' => 1, 'idProductAttribute' => 1, 'quantity' => 2],
            ], true],
            'product zero' => ['0-0:1', [], true],
            'quantity too large for the cart' => ['1-1:99999999999', [], true],
            'script' => ['<script>alert(1)</script>:1', [], true],
            'trailing comma' => ['6-0:1,', [
                ['idProduct' => 6, 'idProductAttribute' => 0, 'quantity' => 1],
            ], false],
            'empty' => ['', [], false],
            'missing' => [false, [], false],
            'array' => [['1-1:2'], [], false],
        ];
    }

    public function testKeepTrackingParameters()
    {
        $this->assertSame(
            ['fbclid' => 'abc', 'utm_source' => 'ig', 'cart_origin' => 'instagram'],
            CheckoutUrlUtility::keepTrackingParameters([
                'products' => '1-1:2',
                'coupon' => 'SALE',
                'fbclid' => 'abc',
                'utm_source' => 'ig',
                'utm_medium' => ['array'],
                'cart_origin' => 'instagram',
                'controller' => 'checkout',
                'back' => 'https://example.com',
            ])
        );
    }
}
