<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Provider;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Domain\Http\Response;
use PrestaShop\Module\PrestashopFacebook\Factory\ApiClientFactoryInterface;
use PrestaShop\Module\PrestashopFacebook\Http\HttpClient;
use PrestaShop\Module\PrestashopFacebook\Provider\ProductExclusionProvider;
use PrestaShop\Module\PrestashopFacebook\Tests\Unit\Mock\ConfigurationAdapterMock;

class ProductExclusionProviderTest extends TestCase
{
    /**
     * @dataProvider normalizeIdsDataProvider
     */
    public function testNormalizeIds($input, $expected)
    {
        $this->assertSame($expected, ProductExclusionProvider::normalizeIds($input));
    }

    public function normalizeIdsDataProvider()
    {
        return [
            'not an array' => ['12', []],
            'null' => [null, []],
            'ints kept in order' => [[3, 1, 2], [3, 1, 2]],
            'numeric strings cast' => [['4', '05', 6], [4, 5, 6]],
            'duplicates dropped' => [[1, '1', 2, 2], [1, 2]],
            'negatives and zero dropped' => [[-1, 0, '-3', 7], [7]],
            'non ints dropped' => [['abc', 1.5, '2.0', true, null, [], '1e3', ' 8', 9], [9]],
            'integral floats kept' => [[10.0], [10]],
        ];
    }

    public function testGetReturnsStoredExclusions()
    {
        $client = $this->createMock(HttpClient::class);
        $client->expects($this->once())
            ->method('get')
            ->with('/account/ebid/product_exclusions')
            ->willReturn(new Response(200, json_encode(['categoryIds' => [3], 'productIds' => [1, 2]])));

        $actual = $this->createProvider($client, false)->get();

        $this->assertSame(['success' => true, 'categoryIds' => [3], 'productIds' => [1, 2]], $actual);
    }

    public function testGetGivesSuccessFalseOnApiFailure()
    {
        $client = $this->createMock(HttpClient::class);
        $client->method('get')->willReturn(new Response(500, json_encode(['message' => 'boom'])));

        $actual = $this->createProvider($client, false)->get();

        $this->assertFalse($actual['success']);
        $this->assertArrayHasKey('message', $actual);
    }

    public function testSaveSendsNormalizedIdsAndAsksForSyncWhenSyncIsOn()
    {
        $client = $this->createMock(HttpClient::class);
        $client->expects($this->once())
            ->method('put')
            ->with(
                '/account/ebid/product_exclusions',
                json_encode(['categoryIds' => [3, 4], 'productIds' => [1]])
            )
            ->willReturn(new Response(200, json_encode(['categoryIds' => [3, 4], 'productIds' => [1]])));
        $client->expects($this->once())
            ->method('post')
            ->with('/account/ebid/start_product_sync', json_encode(['turnOn' => true]))
            ->willReturn(new Response(201, ''));

        $actual = $this->createProvider($client, true)->save([3, '4', 3, -2], ['1', 'x']);

        $this->assertSame(['success' => true, 'categoryIds' => [3, 4], 'productIds' => [1]], $actual);
    }

    public function testSaveDoesNotAskForSyncWhenSyncIsOff()
    {
        $client = $this->createMock(HttpClient::class);
        $client->method('put')
            ->willReturn(new Response(200, json_encode(['categoryIds' => [], 'productIds' => [5]])));
        $client->expects($this->never())->method('post');

        $actual = $this->createProvider($client, false)->save([], [5]);

        $this->assertSame(['success' => true, 'categoryIds' => [], 'productIds' => [5]], $actual);
    }

    public function testSaveGivesSuccessFalseOnApiFailureAndDoesNotAskForSync()
    {
        $client = $this->createMock(HttpClient::class);
        $client->method('put')->willReturn(new Response(400, json_encode(['message' => 'bad'])));
        $client->expects($this->never())->method('post');

        $actual = $this->createProvider($client, true)->save([1], []);

        $this->assertFalse($actual['success']);
        $this->assertArrayHasKey('message', $actual);
    }

    public function testSaveGivesSuccessFalseWhenTheRequestFails()
    {
        $client = $this->createMock(HttpClient::class);
        $client->method('put')->willThrowException(new \RuntimeException('cURL error (28): timeout'));
        $client->expects($this->never())->method('post');

        $actual = $this->createProvider($client, true)->save([1], []);

        $this->assertFalse($actual['success']);
    }

    public function testSaveStaysSuccessfulWhenTheSyncRequestFails()
    {
        $client = $this->createMock(HttpClient::class);
        $client->method('put')
            ->willReturn(new Response(200, json_encode(['categoryIds' => [1], 'productIds' => []])));
        $client->method('post')->willThrowException(new \RuntimeException('cURL error (28): timeout'));

        $actual = $this->createProvider($client, true)->save([1], []);

        $this->assertSame(['success' => true, 'categoryIds' => [1], 'productIds' => []], $actual);
    }

    private function createProvider(HttpClient $client, $syncOn)
    {
        $configurationAdapter = new ConfigurationAdapterMock(1);
        $configurationAdapter->updateValue(Config::PS_FACEBOOK_EXTERNAL_BUSINESS_ID, 'ebid');
        if ($syncOn) {
            $configurationAdapter->updateValue(Config::PS_FACEBOOK_PRODUCT_SYNC_ON, true);
        }

        $factory = $this->createMock(ApiClientFactoryInterface::class);
        $factory->method('createClient')->willReturn($client);

        return new ProductExclusionProvider($configurationAdapter, $factory);
    }
}
