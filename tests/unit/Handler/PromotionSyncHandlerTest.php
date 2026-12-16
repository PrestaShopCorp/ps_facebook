<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Handler;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\Adapter\EventBusAdapter;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Handler\PromotionSyncHandler;
use PrestaShop\Module\PrestashopFacebook\Repository\SpecificPriceRepository;
use PrestaShop\Module\PrestashopFacebook\Tests\Unit\Mock\ConfigurationAdapterMock;
use PrestaShop\Module\PrestashopFacebook\Tests\Unit\Mock\PromotionSyncStateRepositoryMock;

class PromotionSyncHandlerTest extends TestCase
{
    private const SHOP_ID = 2;
    private const SHOP_GROUP_ID = 1;

    /**
     * @var ConfigurationAdapterMock
     */
    private $configuration;

    /**
     * @var PromotionSyncStateRepositoryMock
     */
    private $states;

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

    /**
     * @var array
     */
    private $queued = [];

    /**
     * @var bool
     */
    private $eventBusFails = false;

    protected function setUp(): void
    {
        $this->now = strtotime('2026-12-16 12:00:00');
        $this->configuration = new ConfigurationAdapterMock(self::SHOP_ID);
        $this->configuration->setFakeData([Config::PS_FACEBOOK_PRODUCT_SYNC_ON => '1']);
        $this->states = new PromotionSyncStateRepositoryMock();
        $this->repository = $this->createMock(SpecificPriceRepository::class);
        $this->eventBus = $this->createMock(EventBusAdapter::class);
        $this->eventBus->method('isAvailable')->willReturn(true);
        $this->eventBus->method('queueProducts')->willReturnCallback(function (array $ids, $shopId) {
            if ($this->eventBusFails) {
                return 0;
            }
            $this->queued[] = $ids;
            self::assertSame(self::SHOP_ID, $shopId);

            return count($ids);
        });
        $this->handler = $this->handler($this->eventBus);
    }

    public function testFirstRunLooksBackSevenDaysInTheShopScope()
    {
        $this->repository->expects($this->once())
            ->method('getProductIdsWithPromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 0, 201)
            ->willReturn([7, 9]);

        self::assertTrue($this->handler->isCheckDue($this->now));
        self::assertSame(2, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame([[7, 9]], $this->queued);
        self::assertSame($this->expectedState(['from' => $this->date(0)]), $this->states->state());
        self::assertFalse($this->handler->isCheckDue($this->now + 1799));
        self::assertTrue($this->handler->isCheckDue($this->now + 1800));
    }

    public function testNextRunStartsWhereThePreviousWindowEnded()
    {
        $this->states->set(['checked_at' => $this->now - 1800, 'from' => $this->date(-1800)]);
        $this->repository->expects($this->once())
            ->method('getProductIdsWithPromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-1800), $this->date(0), 0, 201)
            ->willReturn([]);

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame([], $this->queued);
        self::assertSame($this->date(0), $this->states->state()['from']);
    }

    public function testNothingRunsBeforeThirtyMinutesPassed()
    {
        $this->states->set(['checked_at' => $this->now - 1799, 'from' => $this->date(-1799)]);
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');

        self::assertFalse($this->handler->isCheckDue($this->now));
        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame([], $this->states->history);
    }

    public function testAnOldWindowIsLimitedToSevenDays()
    {
        $this->states->set(['checked_at' => $this->now - 30 * 86400, 'from' => $this->date(-30 * 86400)]);
        $this->repository->expects($this->once())
            ->method('getProductIdsWithPromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 0, 201)
            ->willReturn([]);

        $this->handler->syncStartedAndEndedPromotions(200, $this->now);
    }

    public function testFrontOfficeCapKeepsTheWindowAndContinuesAfterTheLastProduct()
    {
        $this->repository->expects($this->exactly(2))
            ->method('getProductIdsWithPromotionChange')
            ->withConsecutive(
                [self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 0, 21],
                [self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0), 20, 21]
            )
            ->willReturnOnConsecutiveCalls(range(1, 21), [21, 22]);

        self::assertSame(20, $this->handler->syncStartedAndEndedPromotions(PromotionSyncHandler::FRONT_OFFICE_LIMIT, $this->now));
        self::assertSame(
            $this->expectedState(['from' => $this->date(-7 * 86400), 'to' => $this->date(0), 'after' => 20]),
            $this->states->state()
        );

        self::assertFalse($this->handler->isCheckDue($this->now + 59));
        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(20, $this->now + 59));
        self::assertSame(2, $this->handler->syncStartedAndEndedPromotions(20, $this->now + 60));
        self::assertSame([range(1, 20), [21, 22]], $this->queued);
        self::assertSame(
            $this->expectedState(['checked_at' => $this->now + 60, 'from' => $this->date(0)]),
            $this->states->state()
        );
    }

    public function testSyncOffDoesNothingAndKeepsTheState()
    {
        $this->configuration->setFakeData([Config::PS_FACEBOOK_PRODUCT_SYNC_ON => false]);
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');

        self::assertFalse($this->handler->isCheckDue($this->now));
        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertFalse($this->handler->collectSpecificPrice($this->specificPrice(7)));
        self::assertSame(0, $this->handler->flushCollectedProducts($this->now));
        self::assertSame([], $this->states->history);
        self::assertSame([], $this->queued);
    }

    public function testEventBusMissingThrottlesButKeepsTheWindowForLater()
    {
        $eventBus = $this->createMock(EventBusAdapter::class);
        $eventBus->method('isAvailable')->willReturn(false);
        $eventBus->expects($this->never())->method('queueProducts');
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');
        $handler = $this->handler($eventBus);

        self::assertSame(0, $handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame($this->expectedState([]), $this->states->state());
        self::assertTrue($handler->collectSpecificPrice($this->specificPrice(7)));
        self::assertSame(0, $handler->flushCollectedProducts($this->now));
        self::assertSame([], $this->states->state()['pending']);
    }

    public function testTheRunIsClaimedBeforeTheWork()
    {
        $this->repository->method('hasShopWidePromotionChange')->willReturnCallback(function () {
            self::assertSame($this->now, $this->states->state()['checked_at']);
            throw new \RuntimeException('database is gone');
        });

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame($this->expectedState([]), $this->states->state());
    }

    public function testARunClaimedByAnotherRequestDoesNothing()
    {
        $this->states->set(['checked_at' => $this->now - 1800, 'from' => $this->date(-1800)]);
        $claimedByOther = $this->expectedState(['from' => $this->date(-1800)]);
        $this->states->changedByAnotherRequest($claimedByOther);
        $this->repository->expects($this->never())->method('hasShopWidePromotionChange');
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame([], $this->queued);
        self::assertSame($claimedByOther, $this->states->state());
    }

    public function testFirstRunLosesWhenAnotherRequestCreatedTheStateFirst()
    {
        $claimedByOther = $this->expectedState([]);
        $this->states->changedByAnotherRequest($claimedByOther);
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame($claimedByOther, $this->states->state());
    }

    public function testWindowIsNotAdvancedWhenNothingCouldBeQueued()
    {
        $this->states->set(['checked_at' => $this->now - 1800, 'from' => $this->date(-1800)]);
        $this->repository->expects($this->exactly(2))
            ->method('getProductIdsWithPromotionChange')
            ->withConsecutive(
                [self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-1800), $this->date(0), 0, 201],
                [self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-1800), $this->date(1800), 0, 201]
            )
            ->willReturn([7]);
        $this->eventBusFails = true;

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(200, $this->now));
        self::assertSame(
            $this->expectedState(['from' => $this->date(-1800), 'failed' => true]),
            $this->states->state()
        );
        self::assertFalse($this->handler->isCheckDue($this->now + 1799));

        $this->eventBusFails = false;
        self::assertSame(1, $this->handler->syncStartedAndEndedPromotions(200, $this->now + 1800));
        self::assertSame(
            $this->expectedState(['checked_at' => $this->now + 1800, 'from' => $this->date(1800)]),
            $this->states->state()
        );
    }

    public function testAFailingBatchIsKeptAndRetriedAtTheLongInterval()
    {
        $pending = ['checked_at' => $this->now - 60, 'from' => $this->date(-3600), 'to' => $this->date(-60), 'after' => 20];
        $this->states->set($pending);
        $this->repository->method('getProductIdsWithPromotionChange')->willReturn([21]);
        $this->eventBusFails = true;

        self::assertSame(0, $this->handler->syncStartedAndEndedPromotions(20, $this->now));
        self::assertSame($this->expectedState(['checked_at' => $this->now, 'failed' => true] + $pending), $this->states->state());
        self::assertFalse($this->handler->isCheckDue($this->now + 60));
        self::assertTrue($this->handler->isCheckDue($this->now + 1800));
    }

    public function testShopWidePromotionQueuesAllShopProductsInBatches()
    {
        $this->repository->expects($this->once())
            ->method('hasShopWidePromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(-7 * 86400), $this->date(0))
            ->willReturn(true);
        $this->repository->expects($this->never())->method('getProductIdsWithPromotionChange');
        $this->repository->expects($this->exactly(2))
            ->method('getShopProductIds')
            ->withConsecutive([self::SHOP_ID, 0, 3], [self::SHOP_ID, 2, 3])
            ->willReturnOnConsecutiveCalls([1, 2, 3], [3]);

        self::assertSame(2, $this->handler->syncStartedAndEndedPromotions(2, $this->now));
        self::assertSame(
            $this->expectedState(['from' => $this->date(-7 * 86400), 'to' => $this->date(0), 'after' => 2, 'all' => true]),
            $this->states->state()
        );

        self::assertSame(1, $this->handler->syncStartedAndEndedPromotions(2, $this->now + 60));
        self::assertSame([[1, 2], [3]], $this->queued);
        self::assertSame(
            $this->expectedState(['checked_at' => $this->now + 60, 'from' => $this->date(0)]),
            $this->states->state()
        );
    }

    public function testSpecificPriceChangesAreCollectedAndQueuedOnceAtTheEndOfTheRequest()
    {
        self::assertTrue($this->handler->collectSpecificPrice($this->specificPrice(7)));
        self::assertTrue($this->handler->collectSpecificPrice($this->specificPrice(9, self::SHOP_ID)));
        self::assertTrue($this->handler->collectSpecificPrice($this->specificPrice(7)));
        self::assertSame([], $this->queued);

        self::assertSame(2, $this->handler->flushCollectedProducts($this->now));
        self::assertSame([[7, 9]], $this->queued);
        self::assertSame(0, $this->handler->flushCollectedProducts($this->now));
        self::assertSame([], $this->states->history);
    }

    public function testCollectedProductsOverTheCapAreStoredAndDrainedByTheCheck()
    {
        $this->states->set(['checked_at' => $this->now, 'from' => $this->date(0)]);
        foreach (range(1, 230) as $productId) {
            $this->handler->collectSpecificPrice($this->specificPrice($productId));
        }

        self::assertSame(200, $this->handler->flushCollectedProducts($this->now));
        self::assertSame([range(1, 200)], $this->queued);
        self::assertSame(range(201, 230), $this->states->state()['pending']);
        self::assertFalse($this->handler->isCheckDue($this->now + 59));

        $this->repository->expects($this->once())
            ->method('getProductIdsWithPromotionChange')
            ->with(self::SHOP_ID, self::SHOP_GROUP_ID, $this->date(0), $this->date(60), 0, 11)
            ->willReturn([]);

        self::assertSame(20, $this->handler->syncStartedAndEndedPromotions(20, $this->now + 60));
        self::assertSame(10, $this->handler->syncStartedAndEndedPromotions(20, $this->now + 120));
        self::assertSame([range(1, 200), range(201, 220), range(221, 230)], $this->queued);
        self::assertSame(
            $this->expectedState(['checked_at' => $this->now + 120, 'from' => $this->date(60)]),
            $this->states->state()
        );
    }

    public function testCollectedProductsAreStoredWhenTheQueueFails()
    {
        $this->handler->collectSpecificPrice($this->specificPrice(7));
        $this->eventBusFails = true;

        self::assertSame(0, $this->handler->flushCollectedProducts($this->now));
        self::assertSame([7], $this->states->state()['pending']);
    }

    public function testProductsStoredDuringARunAreNotLostWhenTheRunSaves()
    {
        $this->states->set(['checked_at' => $this->now - 60, 'from' => $this->date(-60), 'pending' => [5]]);
        $this->repository->method('getProductIdsWithPromotionChange')->willReturnCallback(function () {
            $this->states->changedByAnotherRequest($this->expectedState(['from' => $this->date(-60), 'pending' => [5, 6]]));

            return [];
        });

        self::assertSame(1, $this->handler->syncStartedAndEndedPromotions(20, $this->now));
        self::assertSame([[5]], $this->queued);
        self::assertSame([6], $this->states->state()['pending']);
    }

    public function testTooManyStoredProductsOrAShopWideChangeSwitchToAllShopProducts()
    {
        $this->states->set(['checked_at' => $this->now, 'from' => $this->date(0), 'pending' => range(1000, 1900)]);
        foreach (range(1, 400) as $productId) {
            $this->handler->collectSpecificPrice($this->specificPrice($productId));
        }
        $this->handler->flushCollectedProducts($this->now + 10);

        $expected = $this->expectedState(['from' => $this->date(0), 'to' => $this->date(10), 'all' => true]);
        self::assertSame($expected, $this->states->state());

        $this->states->set(['checked_at' => $this->now, 'from' => $this->date(0)]);
        $this->queued = [];
        self::assertTrue($this->handler->collectSpecificPrice($this->specificPrice(0)));
        self::assertSame(0, $this->handler->flushCollectedProducts($this->now + 10));
        self::assertSame([], $this->queued);
        self::assertSame($expected, $this->states->state());
    }

    public function testSpecificPriceOfACartOrAnotherShopIsIgnored()
    {
        self::assertFalse($this->handler->collectSpecificPrice($this->specificPrice(7, 0, 15)));
        self::assertFalse($this->handler->collectSpecificPrice($this->specificPrice(7, 3)));
        self::assertFalse($this->handler->collectSpecificPrice(null));
        self::assertSame(0, $this->handler->flushCollectedProducts($this->now));
        self::assertSame([], $this->queued);
    }

    private function handler($eventBus)
    {
        return new PromotionSyncHandler(
            $this->configuration,
            $this->states,
            $this->repository,
            $eventBus,
            self::SHOP_ID,
            self::SHOP_GROUP_ID
        );
    }

    private function expectedState(array $overrides)
    {
        return array_merge(
            ['checked_at' => $this->now, 'from' => '', 'to' => '', 'after' => 0, 'all' => false, 'failed' => false, 'pending' => []],
            $overrides
        );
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
}
