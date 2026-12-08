<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Provider;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Provider\MultishopDataProvider;
use PrestaShop\Module\PrestashopFacebook\Repository\ShopRepository;
use PrestaShop\Module\PrestashopFacebook\Tests\Unit\Mock\ConfigurationAdapterMock;
use PrestaShop\Module\Ps_facebook\Tracker\Segment;

class MultishopDataProviderTest extends TestCase
{
    public function testNoOtherShops()
    {
        $provider = $this->createProvider('111', '999', []);

        $this->assertSame([], $provider->getShopNamesSharingCatalog(1));
        $this->assertSame([], $provider->getShopNamesSharingPixel(1));
        $this->assertFalse($provider->isShopInCatalogConflict(1));
    }

    public function testOtherShopWithDifferentCatalog()
    {
        $provider = $this->createProvider('111', '999', [
            $this->shopRow(2, 'Shop DE', '222', '888'),
        ]);

        $this->assertSame([], $provider->getShopNamesSharingCatalog(1));
        $this->assertSame([], $provider->getShopNamesSharingPixel(1));
        $this->assertFalse($provider->isShopInCatalogConflict(1));
    }

    public function testOtherShopWithSameCatalogIsInConflict()
    {
        $provider = $this->createProvider('111', '999', [
            $this->shopRow(2, 'Shop DE', '111', '888'),
            $this->shopRow(3, 'Shop FR', '333', '777'),
        ], true);

        $this->assertSame(['Shop DE'], $provider->getShopNamesSharingCatalog(1));
        $this->assertTrue($provider->isShopInCatalogConflict(1));
    }

    public function testSeveralOtherShopsWithSameCatalog()
    {
        $provider = $this->createProvider('111', '', [
            $this->shopRow(2, 'Shop DE', '111', null),
            $this->shopRow(3, 'Shop FR', '111', null),
        ]);

        $this->assertSame(['Shop DE', 'Shop FR'], $provider->getShopNamesSharingCatalog(1));
    }

    public function testCurrentShopRowIsIgnored()
    {
        $provider = $this->createProvider('111', '999', [
            $this->shopRow(1, 'Shop LT', '111', '999'),
        ]);

        $this->assertSame([], $provider->getShopNamesSharingCatalog(1));
        $this->assertSame([], $provider->getShopNamesSharingPixel(1));
    }

    public function testEmptyCurrentCatalogNeverConflicts()
    {
        $provider = $this->createProvider('', '', [
            $this->shopRow(2, 'Shop DE', '', ''),
            $this->shopRow(3, 'Shop FR', null, null),
        ]);

        $this->assertSame([], $provider->getShopNamesSharingCatalog(1));
        $this->assertSame([], $provider->getShopNamesSharingPixel(1));
        $this->assertFalse($provider->isShopInCatalogConflict(1));
    }

    public function testMissingCurrentCatalogNeverConflicts()
    {
        $provider = $this->createProvider(false, false, [
            $this->shopRow(2, 'Shop DE', '', null),
        ]);

        $this->assertSame([], $provider->getShopNamesSharingCatalog(1));
        $this->assertFalse($provider->isShopInCatalogConflict(1));
    }

    public function testEmptyOtherCatalogDoesNotConflict()
    {
        $provider = $this->createProvider('111', '999', [
            $this->shopRow(2, 'Shop DE', '', ''),
            $this->shopRow(3, 'Shop FR', null, null),
        ]);

        $this->assertSame([], $provider->getShopNamesSharingCatalog(1));
        $this->assertFalse($provider->isShopInCatalogConflict(1));
    }

    public function testSharedPixelIsReportedWithoutCatalogConflict()
    {
        $provider = $this->createProvider('111', '999', [
            $this->shopRow(2, 'Shop DE', '222', '999'),
        ]);

        $this->assertSame(['Shop DE'], $provider->getShopNamesSharingPixel(1));
        $this->assertSame([], $provider->getShopNamesSharingCatalog(1));
        $this->assertFalse($provider->isShopInCatalogConflict(1));
    }

    public function testSharedPixelAndCatalog()
    {
        $provider = $this->createProvider('111', '999', [
            $this->shopRow(2, 'Shop DE', '111', '999'),
        ], true);

        $this->assertSame(['Shop DE'], $provider->getShopNamesSharingPixel(1));
        $this->assertSame(['Shop DE'], $provider->getShopNamesSharingCatalog(1));
        $this->assertTrue($provider->isShopInCatalogConflict(1));
    }

    public function testOtherShopNamesWithCatalog()
    {
        $provider = $this->createProvider(false, false, [
            $this->shopRow(1, 'Shop LT', '111', null),
            $this->shopRow(2, 'Shop DE', '222', null),
            $this->shopRow(3, 'Shop FR', '', null),
            $this->shopRow(4, 'Shop ES', null, null),
            $this->shopRow(5, 'Shop IT', '111', null),
        ]);

        $this->assertSame(['Shop DE', 'Shop IT'], $provider->getOtherShopNamesWithCatalog(1));
    }

    public function testOtherShopNamesWithCatalogWhenNoOtherShopIsConnected()
    {
        $provider = $this->createProvider('111', '999', [
            $this->shopRow(2, 'Shop DE', '', ''),
        ]);

        $this->assertSame([], $provider->getOtherShopNamesWithCatalog(1));
    }

    /**
     * @param string|false $catalogId
     * @param string|false $pixelId
     * @param array $otherShops
     * @param bool $expectTracking
     *
     * @return MultishopDataProvider
     */
    private function createProvider($catalogId, $pixelId, array $otherShops, $expectTracking = false)
    {
        $shopRepository = $this->getMockBuilder(ShopRepository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $shopRepository->method('getOtherShopsFacebookAssets')->willReturn($otherShops);

        $segment = $this->getMockBuilder(Segment::class)
            ->disableOriginalConstructor()
            ->getMock();
        $segment->expects($expectTracking ? $this->once() : $this->never())->method('track');

        $configurationAdapter = new ConfigurationAdapterMock(1);
        if ($catalogId !== false) {
            $configurationAdapter->updateValue(Config::PS_FACEBOOK_CATALOG_ID, $catalogId);
        }
        if ($pixelId !== false) {
            $configurationAdapter->updateValue(Config::PS_PIXEL_ID, $pixelId);
        }

        return new MultishopDataProvider($shopRepository, $segment, $configurationAdapter);
    }

    /**
     * @param int $shopId
     * @param string $name
     * @param string|null $catalogId
     * @param string|null $pixelId
     *
     * @return array
     */
    private function shopRow($shopId, $name, $catalogId, $pixelId)
    {
        return [
            'id_shop' => (string) $shopId,
            'name' => $name,
            'catalog_id' => $catalogId,
            'pixel_id' => $pixelId,
        ];
    }
}
