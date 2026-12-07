<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Handler;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\Adapter\ConfigurationAdapter;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Handler\ConfigurationHandler;

class ConfigurationHandlerTest extends TestCase
{
    public function testCleanOnboardingConfigurationOnlyDeletesCurrentShopValues()
    {
        $deletedKeys = [];
        $configurationAdapter = $this->createConfigurationAdapterMock($deletedKeys);

        (new ConfigurationHandler($configurationAdapter))->cleanOnboardingConfiguration();

        $this->assertContains(Config::PS_FACEBOOK_USER_ACCESS_TOKEN, $deletedKeys);
        $this->assertContains(Config::PS_FACEBOOK_CATALOG_ID, $deletedKeys);
        $this->assertContains(Config::PS_PIXEL_ID, $deletedKeys);
        $this->assertContains(Config::PS_FACEBOOK_PRODUCT_SYNC_ON, $deletedKeys);
        $this->assertContains(Config::FBE_FEATURE_CONFIGURATION . Config::AVAILABLE_FBE_FEATURES[0], $deletedKeys);
    }

    public function testOnboardingOnlyDeletesCurrentShopValues()
    {
        $deletedKeys = [];
        $configurationAdapter = $this->createConfigurationAdapterMock($deletedKeys);
        $configurationAdapter->method('updateValue')->willReturn(true);

        (new ConfigurationHandler($configurationAdapter))->handle([
            'access_token' => 'token',
            'fbe' => [
                'pixel_id' => '999',
                'catalog_id' => '111',
            ],
        ]);

        $this->assertSame(
            [
                Config::PS_FACEBOOK_USER_ACCESS_TOKEN_EXPIRATION_DATE,
                Config::PS_FACEBOOK_SYSTEM_ACCESS_TOKEN,
                Config::PS_FACEBOOK_CAPI_TEST_EVENT_CODE,
            ],
            $deletedKeys
        );
    }

    /**
     * @param array $deletedKeys
     *
     * @return ConfigurationAdapter|\PHPUnit\Framework\MockObject\MockObject
     */
    private function createConfigurationAdapterMock(array &$deletedKeys)
    {
        $configurationAdapter = $this->getMockBuilder(ConfigurationAdapter::class)
            ->setConstructorArgs([1])
            ->setMethods(['deleteByName', 'deleteFromContext', 'updateValue'])
            ->getMock();

        $configurationAdapter->expects($this->never())->method('deleteByName');
        $configurationAdapter->method('deleteFromContext')->willReturnCallback(
            function ($key) use (&$deletedKeys) {
                $deletedKeys[] = $key;

                return true;
            }
        );

        return $configurationAdapter;
    }
}
