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

namespace PrestaShop\Module\PrestashopFacebook\Repository;

use Db;

class SpecificPriceRepository
{
    public const EMPTY_DATE = '0000-00-00 00:00:00';

    /**
     * @param int $shopId
     * @param int $shopGroupId
     * @param string $from
     * @param string $to
     * @param int $afterProductId
     * @param int $limit
     *
     * @return int[]
     */
    public function getProductIdsWithPromotionChange($shopId, $shopGroupId, $from, $to, $afterProductId, $limit)
    {
        return $this->getProductIds(
            'SELECT DISTINCT sp.`id_product`
            FROM `' . _DB_PREFIX_ . 'specific_price` sp
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                ON ps.`id_product` = sp.`id_product` AND ps.`id_shop` = ' . (int) $shopId . '
            WHERE sp.`id_product` > ' . (int) $afterProductId . '
                AND ' . $this->getPromotionChangeCondition($shopId, $shopGroupId, $from, $to) . '
            ORDER BY sp.`id_product` ASC
            LIMIT ' . (int) $limit
        );
    }

    /**
     * @param int $shopId
     * @param int $shopGroupId
     * @param string $from
     * @param string $to
     *
     * @return bool
     */
    public function hasShopWidePromotionChange($shopId, $shopGroupId, $from, $to)
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT sp.`id_specific_price`
            FROM `' . _DB_PREFIX_ . 'specific_price` sp
            WHERE sp.`id_product` = 0
                AND ' . $this->getPromotionChangeCondition($shopId, $shopGroupId, $from, $to),
            false
        );
    }

    /**
     * @param int $shopId
     * @param int $afterProductId
     * @param int $limit
     *
     * @return int[]
     */
    public function getShopProductIds($shopId, $afterProductId, $limit)
    {
        return $this->getProductIds(
            'SELECT ps.`id_product`
            FROM `' . _DB_PREFIX_ . 'product_shop` ps
            WHERE ps.`id_shop` = ' . (int) $shopId . '
                AND ps.`id_product` > ' . (int) $afterProductId . '
            ORDER BY ps.`id_product` ASC
            LIMIT ' . (int) $limit
        );
    }

    /**
     * @param string $query
     *
     * @return int[]
     */
    private function getProductIds($query)
    {
        $rows = Db::getInstance()->executeS($query, true, false);

        if (!is_array($rows)) {
            return [];
        }

        return array_map('intval', array_column($rows, 'id_product'));
    }

    /**
     * @param int $shopId
     * @param int $shopGroupId
     * @param string $from
     * @param string $to
     *
     * @return string
     */
    private function getPromotionChangeCondition($shopId, $shopGroupId, $from, $to)
    {
        $from = pSQL($from);
        $to = pSQL($to);

        return 'sp.`id_shop` IN (0, ' . (int) $shopId . ')
            AND sp.`id_shop_group` IN (0, ' . (int) $shopGroupId . ')
            AND sp.`id_cart` = 0
            AND (
                (sp.`from` != "' . self::EMPTY_DATE . '" AND sp.`from` > "' . $from . '" AND sp.`from` <= "' . $to . '")
                OR (sp.`to` != "' . self::EMPTY_DATE . '" AND sp.`to` > "' . $from . '" AND sp.`to` <= "' . $to . '")
            )';
    }
}
