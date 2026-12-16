<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Integration\Repository;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\Repository\SpecificPriceRepository;

class SpecificPriceRepositoryTest extends TestCase
{
    private const FROM = '2098-01-01 00:00:00';
    private const TO = '2098-01-31 00:00:00';

    /**
     * @var SpecificPriceRepository
     */
    private $repository;

    /**
     * @var int
     */
    private $shopId;

    /**
     * @var int
     */
    private $shopGroupId;

    /**
     * @var int[]
     */
    private $productIds;

    /**
     * @var int[]
     */
    private $insertedIds = [];

    protected function setUp(): void
    {
        if (!defined('_PS_VERSION_') || !class_exists('Db')) {
            $this->markTestSkipped('Needs a PrestaShop with a database: load its config/config.inc.php in the bootstrap.');
        }

        $shop = \Context::getContext()->shop;
        $this->shopId = (int) $shop->id;
        $this->shopGroupId = (int) $shop->id_shop_group;
        $this->repository = new SpecificPriceRepository();
        $this->productIds = $this->repository->getShopProductIds($this->shopId, 0, 3);
        if (count($this->productIds) < 3) {
            $this->markTestSkipped('Needs a shop with at least 3 products.');
        }
    }

    protected function tearDown(): void
    {
        if (!empty($this->insertedIds)) {
            \Db::getInstance()->delete('specific_price', '`id_specific_price` IN (' . implode(',', $this->insertedIds) . ')');
        }
    }

    public function testFindsProductsWhosePromotionStartedOrEndedInTheWindow()
    {
        list($ending, $starting, $outside) = $this->productIds;
        $this->insertSpecificPrice($ending, ['from' => '2097-12-01 00:00:00', 'to' => '2098-01-15 00:00:00']);
        $this->insertSpecificPrice($starting, ['from' => self::TO, 'id_shop' => $this->shopId]);
        $this->insertSpecificPrice($outside, ['from' => self::FROM, 'to' => '2098-02-01 00:00:00']);
        $this->insertSpecificPrice($outside, []);
        $this->insertSpecificPrice($outside, ['to' => '2098-01-15 00:00:00', 'id_cart' => 999999]);
        $this->insertSpecificPrice($outside, ['to' => '2098-01-15 00:00:00', 'id_shop' => $this->shopId + 1000]);
        $this->insertSpecificPrice($outside, ['to' => '2098-01-15 00:00:00', 'id_shop_group' => $this->shopGroupId + 1000]);

        self::assertSame([$ending, $starting], $this->find(0, 10));
        self::assertSame([$ending], $this->find(0, 1));
        self::assertSame([$starting], $this->find($ending, 10));
        self::assertSame([], $this->repository->getProductIdsWithPromotionChange($this->shopId + 1000, $this->shopGroupId, self::FROM, self::TO, 0, 10));
        self::assertFalse($this->repository->hasShopWidePromotionChange($this->shopId, $this->shopGroupId, self::FROM, self::TO));
    }

    public function testFindsAShopWidePromotionAndListsShopProductsInOrder()
    {
        $this->insertSpecificPrice(0, ['to' => '2098-01-15 00:00:00']);

        self::assertTrue($this->repository->hasShopWidePromotionChange($this->shopId, $this->shopGroupId, self::FROM, self::TO));
        self::assertFalse($this->repository->hasShopWidePromotionChange($this->shopId, $this->shopGroupId, self::TO, '2098-03-01 00:00:00'));
        self::assertSame([], $this->find(0, 10));
        self::assertSame(array_slice($this->productIds, 1, 2), $this->repository->getShopProductIds($this->shopId, $this->productIds[0], 2));
    }

    private function find($afterProductId, $limit)
    {
        return $this->repository->getProductIdsWithPromotionChange($this->shopId, $this->shopGroupId, self::FROM, self::TO, $afterProductId, $limit);
    }

    private function insertSpecificPrice($productId, array $values)
    {
        $db = \Db::getInstance();
        $db->insert('specific_price', array_merge([
            'id_specific_price_rule' => 0,
            'id_cart' => 0,
            'id_product' => (int) $productId,
            'id_shop' => 0,
            'id_shop_group' => 0,
            'id_currency' => 0,
            'id_country' => 0,
            'id_group' => 0,
            'id_customer' => 987654,
            'id_product_attribute' => 0,
            'price' => -1,
            'from_quantity' => 1,
            'reduction' => 0.1,
            'reduction_tax' => 1,
            'reduction_type' => 'percentage',
            'from' => SpecificPriceRepository::EMPTY_DATE,
            'to' => SpecificPriceRepository::EMPTY_DATE,
        ], $values));
        $this->insertedIds[] = (int) $db->Insert_ID();
    }
}
