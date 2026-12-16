<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Adapter;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PrestashopFacebook\Adapter\EventBusAdapter;

class EventBusAdapterTest extends TestCase
{
    public function testMissingModuleQueuesNothing()
    {
        $adapter = new TestableEventBusAdapter(null);

        self::assertFalse($adapter->isAvailable());
        self::assertSame(0, $adapter->queueProducts([7], 2));
        self::assertSame([], $adapter->loadedProducts);
    }

    public function testModuleWithoutTheProductHookQueuesNothing()
    {
        $adapter = new TestableEventBusAdapter(new \stdClass());

        self::assertFalse($adapter->isAvailable());
        self::assertSame(0, $adapter->queueProducts([7], 2));
    }

    public function testEachProductGoesOnceThroughTheProductSaveHookInTheShop()
    {
        $module = new FakeEventBusModule();
        $adapter = new TestableEventBusAdapter($module);

        self::assertTrue($adapter->isAvailable());
        self::assertSame(2, $adapter->queueProducts([7, '9', 7], 2));
        self::assertSame([7, 9], $module->received);
        self::assertSame([[7, 2], [9, 2]], $adapter->loadedProducts);
    }

    public function testProductThatDoesNotLoadIsSkipped()
    {
        $module = new FakeEventBusModule();
        $adapter = new TestableEventBusAdapter($module, [9]);

        self::assertSame(1, $adapter->queueProducts([9, 7], 2));
        self::assertSame([7], $module->received);
    }

    public function testFailingHookNeverThrowsAndTheOtherProductsStillGo()
    {
        $module = new FakeEventBusModule([7]);
        $adapter = new TestableEventBusAdapter($module);

        self::assertSame(1, $adapter->queueProducts([7, 9], 2));
        self::assertSame([9], $module->received);
    }

    public function testModuleThatDropsItsFirstCallGetsThatProductAgain()
    {
        FakeEventBusModuleDroppingFirstCall::reset(false);
        $module = new FakeEventBusModuleDroppingFirstCall();
        $adapter = new TestableEventBusAdapter($module);

        self::assertSame(2, $adapter->queueProducts([7, 9], 2));
        self::assertSame([7, 9], $module->received);
        self::assertSame(3, $module->calls);
    }

    public function testNoRepeatWhenTheFirstCallWasAlreadyReceived()
    {
        FakeEventBusModuleDroppingFirstCall::reset(true);
        $module = new FakeEventBusModuleDroppingFirstCall();
        $adapter = new TestableEventBusAdapter($module);

        self::assertSame(2, $adapter->queueProducts([7, 9], 2));
        self::assertSame([7, 9], $module->received);
        self::assertSame(2, $module->calls);
    }

    public function testNoRepeatWhenTheModuleDoesNotUseTheFlagOnThisPage()
    {
        FakeEventBusModuleDroppingFirstCall::reset(false);
        $module = new FakeEventBusModuleDroppingFirstCall(false);
        $adapter = new TestableEventBusAdapter($module);

        self::assertSame(2, $adapter->queueProducts([7, 9], 2));
        self::assertSame([7, 9], $module->received);
        self::assertSame(2, $module->calls);
    }
}

class TestableEventBusAdapter extends EventBusAdapter
{
    public $loadedProducts = [];

    private $module;

    private $missingProductIds;

    public function __construct($module, array $missingProductIds = [])
    {
        $this->module = $module;
        $this->missingProductIds = $missingProductIds;
    }

    protected function getEventBusModule()
    {
        return $this->module;
    }

    protected function getProduct($productId, $shopId)
    {
        if (in_array($productId, $this->missingProductIds, true)) {
            return null;
        }
        $this->loadedProducts[] = [$productId, $shopId];
        $product = new \stdClass();
        $product->id = $productId;

        return $product;
    }
}

class FakeEventBusModule
{
    public $received = [];

    private $failingProductIds;

    public function __construct(array $failingProductIds = [])
    {
        $this->failingProductIds = $failingProductIds;
    }

    public function hookActionObjectProductUpdateAfter($parameters)
    {
        if (in_array($parameters['object']->id, $this->failingProductIds, true)) {
            throw new \RuntimeException('no shop context');
        }
        $this->received[] = $parameters['object']->id;
    }
}

class FakeEventBusModuleDroppingFirstCall
{
    public $received = [];

    public $calls = 0;

    private $usesFlag;

    private static $firstCallReceived = false;

    public function __construct($usesFlag = true)
    {
        $this->usesFlag = $usesFlag;
    }

    public static function reset($firstCallReceived)
    {
        self::$firstCallReceived = $firstCallReceived;
    }

    public function hookActionObjectProductUpdateAfter($parameters)
    {
        ++$this->calls;
        if ($this->usesFlag && !self::$firstCallReceived) {
            self::$firstCallReceived = true;

            return;
        }
        $this->received[] = $parameters['object']->id;
    }
}
