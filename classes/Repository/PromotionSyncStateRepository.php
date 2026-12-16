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

use Configuration;
use Db;
use PrestaShop\Module\PrestashopFacebook\Adapter\ConfigurationAdapter;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use Shop;

class PromotionSyncStateRepository
{
    /**
     * @var ConfigurationAdapter
     */
    private $configurationAdapter;

    /**
     * @var int
     */
    private $shopId;

    /**
     * @param ConfigurationAdapter $configurationAdapter
     * @param int $shopId
     */
    public function __construct(ConfigurationAdapter $configurationAdapter, $shopId)
    {
        $this->configurationAdapter = $configurationAdapter;
        $this->shopId = (int) $shopId;
    }

    /**
     * @return string|false
     */
    public function get()
    {
        $value = $this->configurationAdapter->get(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE);

        return is_string($value) && $value !== '' ? $value : false;
    }

    /**
     * @return string|false
     */
    public function getFresh()
    {
        $value = Db::getInstance()->getValue(
            'SELECT `value` FROM `' . _DB_PREFIX_ . 'configuration`
            WHERE `name` = "' . pSQL(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE) . '"' . $this->getShopRestriction() . '
            ORDER BY `id_configuration` DESC',
            false
        );

        return is_string($value) && $value !== '' ? $value : false;
    }

    /**
     * @param string $value
     *
     * @return bool
     */
    public function save($value)
    {
        return (bool) $this->configurationAdapter->updateValue(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE, $value);
    }

    /**
     * @param string|false $expectedValue
     * @param string $value
     *
     * @return bool
     */
    public function claim($expectedValue, $value)
    {
        if (!is_string($expectedValue) || $expectedValue === '') {
            if ($this->getFresh() !== false) {
                return false;
            }

            return $this->save($value);
        }

        $db = Db::getInstance();
        $db->execute(
            'UPDATE `' . _DB_PREFIX_ . 'configuration`
            SET `value` = "' . pSQL($value) . '", `date_upd` = NOW()
            WHERE `name` = "' . pSQL(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE) . '"
                AND `value` = "' . pSQL($expectedValue) . '"' . $this->getShopRestriction()
        );

        if ((int) $db->Affected_Rows() < 1) {
            return false;
        }

        Configuration::set(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE, $value, null, $this->isMultishop() ? $this->shopId : null);

        return true;
    }

    /**
     * @return string
     */
    private function getShopRestriction()
    {
        if ($this->isMultishop()) {
            return ' AND `id_shop` = ' . $this->shopId;
        }

        return ' AND (`id_shop_group` IS NULL OR `id_shop_group` = 0) AND (`id_shop` IS NULL OR `id_shop` = 0)';
    }

    /**
     * @return bool
     */
    private function isMultishop()
    {
        return (bool) Shop::isFeatureActive();
    }
}
