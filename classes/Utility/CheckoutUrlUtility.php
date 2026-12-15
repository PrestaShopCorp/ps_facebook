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

namespace PrestaShop\Module\Ps_facebook\Utility;

class CheckoutUrlUtility
{
    /**
     * @param mixed $value Products sent by Meta, i.e "1-1:2,6-0:1"
     *
     * @return array{products: array<int, array{idProduct: int, idProductAttribute: int, quantity: int}>, hasInvalid: bool}
     */
    public static function parseProducts($value)
    {
        $products = [];
        $hasInvalid = false;

        foreach (explode(',', is_string($value) ? $value : '') as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }

            if (!preg_match('/^([1-9]\d{0,8})(?:-(\d{1,9}))?:([1-9]\d{0,5})$/', $item, $matches)) {
                $hasInvalid = true;
                continue;
            }

            $idProduct = (int) $matches[1];
            $idProductAttribute = (int) $matches[2];
            $key = $idProduct . '-' . $idProductAttribute;

            if (!isset($products[$key])) {
                $products[$key] = [
                    'idProduct' => $idProduct,
                    'idProductAttribute' => $idProductAttribute,
                    'quantity' => 0,
                ];
            }
            $products[$key]['quantity'] += (int) $matches[3];
        }

        return [
            'products' => array_values($products),
            'hasInvalid' => $hasInvalid,
        ];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, string>
     */
    public static function keepTrackingParameters(array $parameters)
    {
        return array_filter($parameters, function ($value, $name) {
            return is_string($value)
                && (in_array($name, ['fbclid', 'cart_origin'], true) || strpos((string) $name, 'utm_') === 0);
        }, ARRAY_FILTER_USE_BOTH);
    }
}
