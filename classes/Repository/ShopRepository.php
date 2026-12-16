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
use DbQuery;
use PrestaShop\Module\PrestashopFacebook\Config\Config;

class ShopRepository
{
    /**
     * @param int $currentShopId
     *
     * @return array
     */
    public function getOtherShopsFacebookAssets($currentShopId)
    {
        $sql = new DbQuery();

        $sql->select('s.`id_shop`, s.`name`, cc.`value` as catalog_id, cp.`value` as pixel_id');

        $sql->from('shop', 's');
        $sql->leftJoin('configuration', 'cc', 'cc.id_shop = s.id_shop AND cc.name = "' . pSQL(Config::PS_FACEBOOK_CATALOG_ID) . '"');
        $sql->leftJoin('configuration', 'cp', 'cp.id_shop = s.id_shop AND cp.name = "' . pSQL(Config::PS_PIXEL_ID) . '"');

        $sql->where('s.id_shop != ' . (int) $currentShopId);
        $sql->where('s.deleted = 0');
        $sql->orderBy('s.id_shop ASC');

        $result = Db::getInstance()->executeS($sql);

        return is_array($result) ? $result : [];
    }

    /**
     * @param int $currentShopId
     *
     * @return array
     */
    public function getOtherShopsFacebookCredentials($currentShopId)
    {
        $configurationKeys = [
            'catalog_id' => Config::PS_FACEBOOK_CATALOG_ID,
            'user_access_token' => Config::PS_FACEBOOK_USER_ACCESS_TOKEN,
            'user_access_token_expiration_date' => Config::PS_FACEBOOK_USER_ACCESS_TOKEN_EXPIRATION_DATE,
            'business_manager_id' => Config::PS_FACEBOOK_BUSINESS_MANAGER_ID,
        ];

        $sql = new DbQuery();
        $select = ['s.`id_shop`', 's.`name`'];

        $sql->from('shop', 's');

        foreach ($configurationKeys as $column => $configurationKey) {
            $alias = 'c_' . $column;
            $select[] = $alias . '.`value` as ' . $column;
            $sql->leftJoin('configuration', $alias, $alias . '.id_shop = s.id_shop AND ' . $alias . '.name = "' . pSQL($configurationKey) . '"');
        }

        $sql->select(implode(', ', $select));
        $sql->where('s.id_shop != ' . (int) $currentShopId);
        $sql->where('s.deleted = 0');
        $sql->orderBy('s.id_shop ASC');

        $result = Db::getInstance()->executeS($sql);

        return is_array($result) ? $result : [];
    }

    public function getDefaultCategoryShop()
    {
        $sql = new DbQuery();

        $sql->select('id_category');
        $sql->from('shop');

        return Db::getInstance()->executeS($sql)[0];
    }
}
