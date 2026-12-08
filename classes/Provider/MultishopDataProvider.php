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

namespace PrestaShop\Module\PrestashopFacebook\Provider;

use PrestaShop\Module\PrestashopFacebook\Adapter\ConfigurationAdapter;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Repository\ShopRepository;
use PrestaShop\Module\Ps_facebook\Tracker\Segment;
use Shop;

class MultishopDataProvider
{
    /**
     * @var ShopRepository
     */
    private $shopRepository;

    /**
     * @var Segment
     */
    private $segment;

    /**
     * @var ConfigurationAdapter
     */
    private $configurationAdapter;

    public function __construct(
        ShopRepository $shopRepository,
        Segment $segment,
        ConfigurationAdapter $configurationAdapter
    ) {
        $this->shopRepository = $shopRepository;
        $this->segment = $segment;
        $this->configurationAdapter = $configurationAdapter;
    }

    /**
     * @param Shop $currentShop
     *
     * @return bool
     */
    public function isCurrentShopInConflict(Shop $currentShop)
    {
        return $this->isShopInCatalogConflict((int) $currentShop->id);
    }

    /**
     * @param int $currentShopId
     *
     * @return bool
     */
    public function isShopInCatalogConflict($currentShopId)
    {
        if (empty($this->getShopNamesSharingCatalog($currentShopId))) {
            return false;
        }

        $this->segment->setMessage('[FBK] Error: Catalog shared with another shop of the same install');
        $this->segment->track();

        return true;
    }

    /**
     * @param int $currentShopId
     *
     * @return string[]
     */
    public function getShopNamesSharingCatalog($currentShopId)
    {
        return $this->getShopNamesSharingValue($currentShopId, Config::PS_FACEBOOK_CATALOG_ID, 'catalog_id');
    }

    /**
     * @param int $currentShopId
     *
     * @return string[]
     */
    public function getShopNamesSharingPixel($currentShopId)
    {
        return $this->getShopNamesSharingValue($currentShopId, Config::PS_PIXEL_ID, 'pixel_id');
    }

    /**
     * @param int $currentShopId
     *
     * @return string[]
     */
    public function getOtherShopNamesWithCatalog($currentShopId)
    {
        $shopNames = [];

        foreach ($this->shopRepository->getOtherShopsFacebookAssets((int) $currentShopId) as $shopData) {
            if ((int) $shopData['id_shop'] === (int) $currentShopId) {
                continue;
            }

            if (trim((string) $shopData['catalog_id']) === '') {
                continue;
            }

            $shopNames[] = (string) $shopData['name'];
        }

        return $shopNames;
    }

    /**
     * @param int $currentShopId
     * @param string $configurationKey
     * @param string $column
     *
     * @return string[]
     */
    private function getShopNamesSharingValue($currentShopId, $configurationKey, $column)
    {
        $currentValue = trim((string) $this->configurationAdapter->get($configurationKey, null, null, (int) $currentShopId));

        if ($currentValue === '') {
            return [];
        }

        $shopNames = [];

        foreach ($this->shopRepository->getOtherShopsFacebookAssets((int) $currentShopId) as $shopData) {
            if ((int) $shopData['id_shop'] === (int) $currentShopId) {
                continue;
            }

            if (trim((string) $shopData[$column]) !== $currentValue) {
                continue;
            }

            $shopNames[] = (string) $shopData['name'];
        }

        return $shopNames;
    }
}
