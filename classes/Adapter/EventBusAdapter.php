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

namespace PrestaShop\Module\PrestashopFacebook\Adapter;

use Module;
use Product;
use Validate;

class EventBusAdapter
{
    public const MODULE_NAME = 'ps_eventbus';
    public const PRODUCT_HOOK_METHOD = 'hookActionObjectProductUpdateAfter';
    public const FIRST_CALL_FLAG = 'firstCallReceived';

    /**
     * @return bool
     */
    public function isAvailable()
    {
        return $this->getCallableModule() !== null;
    }

    /**
     * @param int[] $productIds
     * @param int $shopId
     *
     * @return int
     */
    public function queueProducts(array $productIds, $shopId)
    {
        $module = $this->getCallableModule();
        if ($module === null) {
            return 0;
        }

        $queued = 0;
        foreach (array_unique(array_map('intval', $productIds)) as $productId) {
            $product = $this->getProduct($productId, (int) $shopId);
            if ($product === null) {
                continue;
            }

            $isFirstCallPending = $this->isFirstCallPending($module);
            if (!$this->callProductHook($module, $product)) {
                continue;
            }
            if ($isFirstCallPending && !$this->isFirstCallPending($module)) {
                $this->callProductHook($module, $product);
            }
            ++$queued;
        }

        return $queued;
    }

    /**
     * @return object|null
     */
    protected function getEventBusModule()
    {
        try {
            if (!Module::isInstalled(self::MODULE_NAME) || !Module::isEnabled(self::MODULE_NAME)) {
                return null;
            }
            $module = Module::getInstanceByName(self::MODULE_NAME);
        } catch (\Throwable $e) {
            return null;
        }

        return is_object($module) ? $module : null;
    }

    /**
     * @param int $productId
     * @param int $shopId
     *
     * @return object|null
     */
    protected function getProduct($productId, $shopId)
    {
        try {
            $product = new Product($productId, false, null, $shopId);
        } catch (\Throwable $e) {
            return null;
        }

        return Validate::isLoadedObject($product) ? $product : null;
    }

    /**
     * @return object|null
     */
    private function getCallableModule()
    {
        $module = $this->getEventBusModule();

        return is_object($module) && is_callable([$module, self::PRODUCT_HOOK_METHOD]) ? $module : null;
    }

    /**
     * @param object $module
     *
     * @return bool
     */
    private function isFirstCallPending($module)
    {
        if (!property_exists($module, self::FIRST_CALL_FLAG)) {
            return false;
        }

        try {
            $property = new \ReflectionProperty($module, self::FIRST_CALL_FLAG);
            $property->setAccessible(true);

            return $property->isStatic() && $property->getValue() === false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param object $module
     * @param object $product
     *
     * @return bool
     */
    private function callProductHook($module, $product)
    {
        try {
            $module->{self::PRODUCT_HOOK_METHOD}(['object' => $product]);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }
}
