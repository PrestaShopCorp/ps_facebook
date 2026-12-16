<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Handler;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\Adapter\EventBusAdapter;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Handler\PromotionSyncHandler;
use PrestaShop\Module\PrestashopFacebook\Repository\SpecificPriceRepository;
use PrestaShop\Module\PrestashopFacebook\Tests\Unit\Mock\ConfigurationAdapterMock;

class PromotionSyncHandlerTest extends TestCase
{
    private const SHOP_ID = 2;
    private const SHOP_GROUP_ID = 1;

    /**
     * @var ConfigurationAdapterMock
     */
    private $configuration;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject&SpecificPriceRepository
     */
    private $repository;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject&EventBusAdapter
     */
    private $eventBus;

    /**
     * @var PromotionSyncHandler
     */
    private $handler;

    /**
     * @var int
     */
    private $now;

    protected function setUp(): void
    {
        $this->now = strtotime('2026-12-16 12:00:00');
        $this->configuration = new ConfigurationAdapterMock(self::SHOP_ID);
        $this->configuration->setFakeData([Config::PS_FACEBOOK_PRODUCT_SYNC_ON => '1']);
        $this->repository = $this->createMock(SpecificPriceRepository::class);
        $this->eventBus = $this->createMock(EventBusAdapter::class);
        $this->eventBus->method('isAvailable')->willReturn(true);
        $this->eventBus->method('queueProducts')->willReturnCallback(function (array $ids) {
            return count($ids);
        });
        $this->handler = new PromotionSyncHandler(
            $this->configuration,
            $this->repository,
            $this->eventBus,
            self::SHOP_ID,
            self::SHOP_GROUP_ID
        );
    }

    public function testFirstRunLooksBackSevenDaysInTheShopScope()
    {
        $this->repository->expects($this->once())
            ->method('getProductIdsWithPromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 0, 201)
            ->willReturn([7, 9]);
        $this->eventBus->expects($this->once())->method('queueProducts')->with([7, 9], self::SHOP_ID);

        self::assertSame(2, $this->handler->syncStartedAndEndedPromotions($this->now));
        self::assertSame(
            ['checked_at' => $this->now, 'from' => $this->date(0), 'to' => '', 'after' => 0],
            $this->state()
        );
    }

    public function testNextRunStartsWhereThePreviousWindowEnded()
    {
        $this->setState(['checked_at' => $this->now - 1800, 'from' => $this->date(-1800), 'to' => '', 'after' => 0]);
        $this->repository->expects($this->once())
            ->method('getProductIdsWithPromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-1800), $this->date(0), 0, 201)
            ->willReturn([]);
        $this->eventBus->expects($this->never())->method('queueProducts');

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions($this->now));
        self::assertSame($this->date(0), $this->state()['from']);
    }

    public function testNothingRunsBeforeThirtyMinutesPassed()
    {
        $state = ['checked_at' => $this->now - 1799, 'from' => $this->date(-1799), 'to' => '', 'after' => 0];
        $this->setState($state);
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');
        $this->eventBus->expects($this->never())->method('queueProducts');

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions($this->now));
        self::assertSame($state, $this->state());
    }

    public function testAnOldWindowIsLimitedToSevenDays()
    {
        $this->setState(['checked_at' => $this->now - 30 * 86400, 'from' => $this->date(-30 * 86400), 'to' => '', 'after' => 0]);
        $this->repository->expects($this->once())
            ->method('getProductIdsWithPromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 0, 201)
            ->willReturn([]);

        $this->handler->syncStartedAndEndedPromotions($this->now);
    }

    public function testCapKeepsTheWindowAndContinuesAfterTheLastProduct()
    {
        $this->repository->expects($this->exactly(2))
            ->method('getProductIdsWithPromotionChange')
            ->withConsecutive(
                [self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 0, 201],
                [self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 200, 201]
            )
            ->willReturnOnConsecutiveCalls(range(1, 201), [201, 202]);
        $this->eventBus->expects($this->exactly(2))
            ->method('queueProducts')
            ->withConsecutive([range(1, 200), self::SHOP_ID], [[201, 202], self::SHOP_ID]);

        self::assertSame(200, $this->handler->syncStartedAndEndedPromotions($this->now));
        self::assertSame(
            ['checked_at' => $this->now, 'from' => $this->date(-7 * 86400), 'to' => $this->date(0), 'after' => 200],
            $this->state()
        );

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions($this->now + 59));
        self::assertSame(2, $this->handler->syncStartedAndEndedPromotions($this->now + 60));
        self::assertSame(
            ['checked_at' => $this->now + 60, 'from' => $this->date(0), 'to' => '', 'after' => 0],
            $this->state()
        );
    }

    public function testSyncOffDoesNothingAndKeepsTheState()
    {
        $this->configuration->setFakeData([Config::PS_FACEBOOK_PRODUCT_SYNC_ON => false]);
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');
        $this->eventBus->expects($this->never())->method('queueProducts');

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions($this->now));
        self::assertFalse($this->configuration->get(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE));
        self::assertSame(0, $this->handler->syncProductOfSpecificPrice($this->specificPrice(7)));
    }

    public function testEventBusMissingThrottlesButKeepsTheWindowForLater()
    {
        $eventBus = $this->createMock(EventBusAdapter::class);
        $eventBus->method('isAvailable')->willReturn(false);
        $eventBus->expects($this->never())->method('queueProducts');
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');
        $handler = new PromotionSyncHandler($this->configuration, $this->repository, $eventBus, self::SHOP_ID, self::SHOP_GROUP_ID);

        self::assertSame(0, $handler->syncStartedAndEndedPromotions($this->now));
        self::assertSame(['checked_at' => $this->now, 'from' => '', 'to' => '', 'after' => 0], $this->state());
    }

    public function testTheTimestampIsWrittenBeforeTheWork()
    {
        $this->repository->method('getProductIdsWithPromotionChange')->willReturnCallback(function () {
            self::assertSame($this->now, $this->state()['checked_at']);
            throw new \RuntimeException('database is gone');
        });

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions($this->now));
        self::assertSame(['checked_at' => $this->now, 'from' => '', 'to' => '', 'after' => 0], $this->state());
    }

    public function testSpecificPriceChangeQueuesItsProductOncePerRequest()
    {
        $this->eventBus->expects($this->once())->method('queueProducts')->with([7], self::SHOP_ID);

        self::assertSame(1, $this->handler->syncProductOfSpecificPrice($this->specificPrice(7)));
        self::assertSame(0, $this->handler->syncProductOfSpecificPrice($this->specificPrice(7, self::SHOP_ID)));
    }

    public function testSpecificPriceOfACartAnotherShopOrNoProductIsIgnored()
    {
        $this->eventBus->expects($this->never())->method('queueProducts');

        self::assertSame(0, $this->handler->syncProductOfSpecificPrice($this->specificPrice(7, 0, 15)));
        self::assertSame(0, $this->handler->syncProductOfSpecificPrice($this->specificPrice(7, 3)));
        self::assertSame(0, $this->handler->syncProductOfSpecificPrice($this->specificPrice(0)));
        self::assertSame(0, $this->handler->syncProductOfSpecificPrice(null));
    }

    private function specificPrice($productId, $shopId = 0, $cartId = 0)
    {
        $specificPrice = new \stdClass();
        $specificPrice->id_product = $productId;
        $specificPrice->id_shop = $shopId;
        $specificPrice->id_cart = $cartId;

        return $specificPrice;
    }

    private function date($offset)
    {
        return date('Y-m-d H:i:s', $this->now + $offset);
    }

    private function state()
    {
        return json_decode($this->configuration->get(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE), true);
    }

    private function setState(array $state)
    {
        $this->configuration->setFakeData([Config::PS_FACEBOOK_PROMOTION_SYNC_STATE => json_encode($state)]);
    }
}
