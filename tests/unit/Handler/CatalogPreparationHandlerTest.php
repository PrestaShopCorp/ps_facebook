<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Handler;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\API\Client\FacebookClient;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Handler\CatalogPreparationHandler;
use PrestaShop\Module\PrestashopFacebook\Repository\ShopRepository;
use PrestaShop\Module\PrestashopFacebook\Tests\Unit\Mock\ConfigurationAdapterMock;

class CatalogPreparationHandlerTest extends TestCase
{
    public function testNoCallWhenNoOtherShop()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->never())->method('createProductCatalog');

        $handler = $this->createHandler([], $facebookClient);

        $this->assertNull($handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testNoCallWhenOtherShopHasNoToken()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->never())->method('createProductCatalog');

        $handler = $this->createHandler([
            $this->shopRow(['user_access_token' => '']),
        ], $facebookClient);

        $this->assertNull($handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testNoCallWhenOtherShopTokenIsExpired()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->never())->method('createProductCatalog');

        $handler = $this->createHandler([
            $this->shopRow(['user_access_token_expiration_date' => (string) (time() - 60)]),
        ], $facebookClient);

        $this->assertNull($handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testNoCallWhenOtherShopHasNoCatalogOrBusinessManager()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->never())->method('createProductCatalog');

        $handler = $this->createHandler([
            $this->shopRow(['catalog_id' => '']),
            $this->shopRow(['id_shop' => '3', 'business_manager_id' => null]),
        ], $facebookClient);

        $this->assertNull($handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testNoCallWhenCurrentShopIsOnboarded()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->never())->method('createProductCatalog');

        $handler = $this->createHandler([$this->shopRow()], $facebookClient, [
            Config::PS_FACEBOOK_USER_ACCESS_TOKEN => 'current-shop-token',
        ]);

        $this->assertNull($handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testCreatesCatalogWithOtherShopUserToken()
    {
        $configurationAdapter = new ConfigurationAdapterMock(2);
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->never())->method('productCatalogExists');
        $facebookClient->expects($this->once())
            ->method('createProductCatalog')
            ->with('145078331377', 'MPS Shop DE Catalog', 'other-shop-user-token')
            ->willReturn('1460958796122023');

        $handler = $this->createHandler([$this->shopRow()], $facebookClient, [], $configurationAdapter);

        $this->assertSame('1460958796122023', $handler->prepareCatalog(2, 'MPS Shop DE'));
        $this->assertSame('1460958796122023', $configurationAdapter->get(Config::PS_FACEBOOK_PREPARED_CATALOG_ID));
    }

    public function testReusesCachedCatalogWhenItStillExists()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->once())
            ->method('productCatalogExists')
            ->with('1460958796122023', 'other-shop-user-token')
            ->willReturn(true);
        $facebookClient->expects($this->never())->method('createProductCatalog');

        $handler = $this->createHandler([$this->shopRow()], $facebookClient, [
            Config::PS_FACEBOOK_PREPARED_CATALOG_ID => '1460958796122023',
        ]);

        $this->assertSame('1460958796122023', $handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testCreatesNewCatalogWhenCachedOneWasDeleted()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->method('productCatalogExists')->willReturn(false);
        $facebookClient->expects($this->once())->method('createProductCatalog')->willReturn('222');

        $handler = $this->createHandler([$this->shopRow()], $facebookClient, [
            Config::PS_FACEBOOK_PREPARED_CATALOG_ID => '1460958796122023',
        ]);

        $this->assertSame('222', $handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testCreatesNewCatalogWhenCachedOneIsUsedByAnotherShop()
    {
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->expects($this->never())->method('productCatalogExists');
        $facebookClient->expects($this->once())->method('createProductCatalog')->willReturn('333');

        $handler = $this->createHandler([
            $this->shopRow(),
            $this->shopRow(['id_shop' => '3', 'catalog_id' => '1460958796122023']),
        ], $facebookClient, [
            Config::PS_FACEBOOK_PREPARED_CATALOG_ID => '1460958796122023',
        ]);

        $this->assertSame('333', $handler->prepareCatalog(2, 'MPS Shop DE'));
    }

    public function testReturnsNullWhenCreationFails()
    {
        $configurationAdapter = new ConfigurationAdapterMock(2);
        $facebookClient = $this->createFacebookClientMock();
        $facebookClient->method('createProductCatalog')->willReturn(null);

        $handler = $this->createHandler([$this->shopRow()], $facebookClient, [], $configurationAdapter);

        $this->assertNull($handler->prepareCatalog(2, 'MPS Shop DE'));
        $this->assertFalse($configurationAdapter->get(Config::PS_FACEBOOK_PREPARED_CATALOG_ID));
    }

    /**
     * @param array $otherShops
     * @param FacebookClient $facebookClient
     * @param array $currentShopConfiguration
     * @param ConfigurationAdapterMock|null $configurationAdapter
     *
     * @return CatalogPreparationHandler
     */
    private function createHandler(
        array $otherShops,
        $facebookClient,
        array $currentShopConfiguration = [],
        $configurationAdapter = null
    ) {
        $shopRepository = $this->getMockBuilder(ShopRepository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $shopRepository->method('getOtherShopsFacebookCredentials')->willReturn($otherShops);

        $configurationAdapter = $configurationAdapter ?: new ConfigurationAdapterMock(2);
        $configurationAdapter->setFakeData($currentShopConfiguration);

        return new CatalogPreparationHandler($shopRepository, $configurationAdapter, $facebookClient);
    }

    /**
     * @return FacebookClient|\PHPUnit\Framework\MockObject\MockObject
     */
    private function createFacebookClientMock()
    {
        return $this->getMockBuilder(FacebookClient::class)
            ->disableOriginalConstructor()
            ->setMethods(['createProductCatalog', 'productCatalogExists'])
            ->getMock();
    }

    /**
     * @param array $overrides
     *
     * @return array
     */
    private function shopRow(array $overrides = [])
    {
        return array_merge([
            'id_shop' => '1',
            'name' => 'MPS Shop LT',
            'catalog_id' => '901613379704296',
            'user_access_token' => 'other-shop-user-token',
            'user_access_token_expiration_date' => (string) (time() + 3600),
            'business_manager_id' => '145078331377',
        ], $overrides);
    }
}
