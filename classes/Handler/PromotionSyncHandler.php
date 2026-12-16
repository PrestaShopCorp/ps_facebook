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
use PrestaShop\Module\PrestashopFacebook\Adapter\EventBusAdapter;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Repository\SpecificPriceRepository;

class PromotionSyncHandler
{
    public const CHECK_INTERVAL = 1800;
    public const PENDING_BATCH_INTERVAL = 60;
    public const FIRST_LOOKBACK = 604800;
    public const MAX_PRODUCTS_PER_RUN = 200;
    public const DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * @var ConfigurationAdapter
     */
    private $configurationAdapter;

    /**
     * @var SpecificPriceRepository
     */
    private $specificPriceRepository;

    /**
     * @var EventBusAdapter
     */
    private $eventBusAdapter;

    /**
     * @var int
     */
    private $shopId;

    /**
     * @var int
     */
    private $shopGroupId;

    /**
     * @var array<int, bool>
     */
    private $queuedProductIds = [];

    /**
     * @param ConfigurationAdapter $configurationAdapter
     * @param SpecificPriceRepository $specificPriceRepository
     * @param EventBusAdapter $eventBusAdapter
     * @param int $shopId
     * @param int $shopGroupId
     */
    public function __construct(
        ConfigurationAdapter $configurationAdapter,
        SpecificPriceRepository $specificPriceRepository,
        EventBusAdapter $eventBusAdapter,
        $shopId,
        $shopGroupId
    ) {
        $this->configurationAdapter = $configurationAdapter;
        $this->specificPriceRepository = $specificPriceRepository;
        $this->eventBusAdapter = $eventBusAdapter;
        $this->shopId = (int) $shopId;
        $this->shopGroupId = (int) $shopGroupId;
    }

    /**
     * @param int|null $now
     *
     * @return int
     */
    public function syncStartedAndEndedPromotions($now = null)
    {
        $now = $now === null ? time() : (int) $now;

        try {
            $state = $this->readState();
            $isBatchPending = $state['from'] !== '' && $state['to'] > $state['from'];
            $interval = $isBatchPending ? self::PENDING_BATCH_INTERVAL : self::CHECK_INTERVAL;
            if ($state['checked_at'] <= $now && $now - $state['checked_at'] < $interval) {
                return 0;
            }

            if (!$this->configurationAdapter->get(Config::PS_FACEBOOK_PRODUCT_SYNC_ON)) {
                return 0;
            }

            if ($isBatchPending) {
                $from = $state['from'];
                $to = $state['to'];
                $afterProductId = $state['after'];
            } else {
                $oldestFrom = date(self::DATE_FORMAT, $now - self::FIRST_LOOKBACK);
                $from = $state['from'] > $oldestFrom ? $state['from'] : $oldestFrom;
                $to = date(self::DATE_FORMAT, $now);
                $afterProductId = 0;
            }

            $state['checked_at'] = $now;
            $this->writeState($state);

            if (!$this->eventBusAdapter->isAvailable()) {
                return 0;
            }

            $productIds = $this->specificPriceRepository->getProductIdsWithPromotionChange(
                $this->shopId,
                $this->shopGroupId,
                $from,
                $to,
                $afterProductId,
                self::MAX_PRODUCTS_PER_RUN + 1
            );

            $hasMore = count($productIds) > self::MAX_PRODUCTS_PER_RUN;
            $productIds = array_slice($productIds, 0, self::MAX_PRODUCTS_PER_RUN);

            $queued = $this->queue($productIds);

            $this->writeState([
                'checked_at' => $now,
                'from' => $hasMore ? $from : $to,
                'to' => $hasMore ? $to : '',
                'after' => $hasMore ? (int) end($productIds) : 0,
            ]);

            return $queued;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param object|mixed $specificPrice
     *
     * @return int
     */
    public function syncProductOfSpecificPrice($specificPrice)
    {
        try {
            if (!is_object($specificPrice) || empty($specificPrice->id_product) || !empty($specificPrice->id_cart)) {
                return 0;
            }

            if (!empty($specificPrice->id_shop) && (int) $specificPrice->id_shop !== $this->shopId) {
                return 0;
            }

            if (!$this->configurationAdapter->get(Config::PS_FACEBOOK_PRODUCT_SYNC_ON)) {
                return 0;
            }

            return $this->queue([(int) $specificPrice->id_product]);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param int[] $productIds
     *
     * @return int
     */
    private function queue(array $productIds)
    {
        $toQueue = [];
        foreach ($productIds as $productId) {
            if (!isset($this->queuedProductIds[(int) $productId])) {
                $toQueue[] = (int) $productId;
                $this->queuedProductIds[(int) $productId] = true;
            }
        }

        if (empty($toQueue)) {
            return 0;
        }

        return $this->eventBusAdapter->queueProducts($toQueue, $this->shopId);
    }

    /**
     * @return array{checked_at: int, from: string, to: string, after: int}
     */
    private function readState()
    {
        $state = json_decode((string) $this->configurationAdapter->get(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE), true);
        if (!is_array($state)) {
            $state = [];
        }

        return [
            'checked_at' => isset($state['checked_at']) ? (int) $state['checked_at'] : 0,
            'from' => isset($state['from']) ? (string) $state['from'] : '',
            'to' => isset($state['to']) ? (string) $state['to'] : '',
            'after' => isset($state['after']) ? (int) $state['after'] : 0,
        ];
    }

    /**
     * @param array{checked_at: int, from: string, to: string, after: int} $state
     *
     * @return void
     */
    private function writeState(array $state)
    {
        $this->configurationAdapter->updateValue(Config::PS_FACEBOOK_PROMOTION_SYNC_STATE, json_encode($state));
    }
}
