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

namespace PrestaShop\Module\PrestashopFacebook\Handler;

use PrestaShop\Module\PrestashopFacebook\Adapter\ConfigurationAdapter;
use PrestaShop\Module\PrestashopFacebook\API\Client\FacebookClient;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Repository\ShopRepository;

class CatalogPreparationHandler
{
    /**
     * @var ShopRepository
     */
    private $shopRepository;

    /**
     * @var ConfigurationAdapter
     */
    private $configurationAdapter;

    /**
     * @var FacebookClient
     */
    private $facebookClient;

    public function __construct(
        ShopRepository $shopRepository,
        ConfigurationAdapter $configurationAdapter,
        FacebookClient $facebookClient
    ) {
        $this->shopRepository = $shopRepository;
        $this->configurationAdapter = $configurationAdapter;
        $this->facebookClient = $facebookClient;
    }

    /**
     * @param string $shopName
     *
     * @return string
     */
    public function getCatalogName($shopName)
    {
        return trim((string) $shopName) . ' Catalog';
    }

    /**
     * @param int $currentShopId
     * @param string $currentShopName
     *
     * @return string|null
     */
    public function prepareCatalog($currentShopId, $currentShopName)
    {
        $currentShopId = (int) $currentShopId;

        if ($this->isShopOnboarded($currentShopId)) {
            return null;
        }

        $otherShops = $this->shopRepository->getOtherShopsFacebookCredentials($currentShopId);
        $donorShop = $this->findDonorShop($otherShops, $currentShopId);

        if ($donorShop === null) {
            return null;
        }

        $accessToken = (string) $donorShop['user_access_token'];
        $preparedCatalogId = trim((string) $this->configurationAdapter->get(Config::PS_FACEBOOK_PREPARED_CATALOG_ID, null, null, $currentShopId));

        if ($preparedCatalogId !== ''
            && !$this->isCatalogUsedByOtherShop($preparedCatalogId, $otherShops, $currentShopId)
            && $this->facebookClient->productCatalogExists($preparedCatalogId, $accessToken)
        ) {
            return $preparedCatalogId;
        }

        $catalogId = $this->facebookClient->createProductCatalog(
            (string) $donorShop['business_manager_id'],
            $this->getCatalogName($currentShopName),
            $accessToken
        );

        if ($catalogId === null) {
            return null;
        }

        $this->configurationAdapter->updateValue(Config::PS_FACEBOOK_PREPARED_CATALOG_ID, $catalogId, false, null, $currentShopId);

        return $catalogId;
    }

    /**
     * @param int $shopId
     *
     * @return bool
     */
    private function isShopOnboarded($shopId)
    {
        return trim((string) $this->configurationAdapter->get(Config::PS_FACEBOOK_USER_ACCESS_TOKEN, null, null, $shopId)) !== ''
            || trim((string) $this->configurationAdapter->get(Config::PS_FACEBOOK_CATALOG_ID, null, null, $shopId)) !== '';
    }

    /**
     * @param array $otherShops
     * @param int $currentShopId
     *
     * @return array|null
     */
    private function findDonorShop(array $otherShops, $currentShopId)
    {
        foreach ($otherShops as $shopData) {
            if ((int) $shopData['id_shop'] === $currentShopId) {
                continue;
            }

            if (trim((string) $shopData['catalog_id']) === ''
                || trim((string) $shopData['user_access_token']) === ''
                || trim((string) $shopData['business_manager_id']) === ''
                || (int) $shopData['user_access_token_expiration_date'] <= time()
            ) {
                continue;
            }

            return $shopData;
        }

        return null;
    }

    /**
     * @param string $catalogId
     * @param array $otherShops
     * @param int $currentShopId
     *
     * @return bool
     */
    private function isCatalogUsedByOtherShop($catalogId, array $otherShops, $currentShopId)
    {
        foreach ($otherShops as $shopData) {
            if ((int) $shopData['id_shop'] !== $currentShopId && trim((string) $shopData['catalog_id']) === $catalogId) {
                return true;
            }
        }

        return false;
    }
}
