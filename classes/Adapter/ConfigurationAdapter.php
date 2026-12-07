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

namespace PrestaShop\Module\PrestashopFacebook\Adapter;

use Configuration;
use Db;

class ConfigurationAdapter
{
    /**
     * @var int
     */
    private $shopId;

    public function __construct($shopId)
    {
        $this->shopId = $shopId;
    }

    public function get($key, $idLang = null, $idShopGroup = null, $idShop = null, $default = false)
    {
        if ($idShop === null) {
            $idShop = $this->shopId;
        }

        return Configuration::get($key, $idLang, $idShopGroup, $idShop, $default);
    }

    public function updateValue($key, $values, $html = false, $idShopGroup = null, $idShop = null)
    {
        if ($idShop === null) {
            $idShop = $this->shopId;
        }

        return Configuration::updateValue($key, $values, $html, $idShopGroup, $idShop);
    }

    public function deleteByName($key)
    {
        return Configuration::deleteByName($key);
    }

    public function deleteFromContext($key)
    {
        $db = Db::getInstance();
        $where = '`name` = "' . pSQL($key) . '" AND `id_shop` = ' . (int) $this->shopId;

        $success = $db->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'configuration_lang`
            WHERE `id_configuration` IN (
                SELECT `id_configuration` FROM (
                    SELECT `id_configuration` FROM `' . _DB_PREFIX_ . 'configuration` WHERE ' . $where . '
                ) AS c
            )'
        );
        $success = $db->delete('configuration', $where) && $success;

        if (method_exists(Configuration::class, 'resetStaticCache')) {
            Configuration::resetStaticCache();
        } elseif (method_exists(Configuration::class, 'clearConfigurationCacheForTesting')) {
            Configuration::clearConfigurationCacheForTesting();
        }

        return $success;
    }
}
