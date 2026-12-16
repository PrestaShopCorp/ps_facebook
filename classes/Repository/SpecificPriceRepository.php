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
        $rows = Db::getInstance()->executeS($this->buildQuery($shopId, $shopGroupId, $from, $to, $afterProductId, $limit));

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
     * @param int $afterProductId
     * @param int $limit
     *
     * @return string
     */
    public function buildQuery($shopId, $shopGroupId, $from, $to, $afterProductId, $limit)
    {
        $from = pSQL($from);
        $to = pSQL($to);
        $emptyDate = '0000-00-00 00:00:00';

        return 'SELECT DISTINCT sp.`id_product`
            FROM `' . _DB_PREFIX_ . 'specific_price` sp
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                ON ps.`id_product` = sp.`id_product` AND ps.`id_shop` = ' . (int) $shopId . '
            WHERE sp.`id_shop` IN (0, ' . (int) $shopId . ')
                AND sp.`id_shop_group` IN (0, ' . (int) $shopGroupId . ')
                AND sp.`id_cart` = 0
                AND sp.`id_product` > ' . (int) $afterProductId . '
                AND (
                    (sp.`from` != "' . $emptyDate . '" AND sp.`from` > "' . $from . '" AND sp.`from` <= "' . $to . '")
                    OR (sp.`to` != "' . $emptyDate . '" AND sp.`to` > "' . $from . '" AND sp.`to` <= "' . $to . '")
                )
            ORDER BY sp.`id_product` ASC
            LIMIT ' . (int) $limit;
    }
}
