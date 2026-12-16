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
use PrestaShop\Module\PrestashopFacebook\Repository\PromotionSyncStateRepository;
use PrestaShop\Module\PrestashopFacebook\Repository\SpecificPriceRepository;

class PromotionSyncHandler
{
    public const CHECK_INTERVAL = 1800;
    public const PENDING_BATCH_INTERVAL = 60;
    public const FIRST_LOOKBACK = 604800;
    public const FRONT_OFFICE_LIMIT = 20;
    public const BACK_OFFICE_LIMIT = 200;
    public const MAX_PENDING_PRODUCTS = 1000;
    public const DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * @var ConfigurationAdapter
     */
    private $configurationAdapter;

    /**
     * @var PromotionSyncStateRepository
     */
    private $stateRepository;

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
    private $collectedProductIds = [];

    /**
     * @var bool
     */
    private $collectedShopWideChange = false;

    /**
     * @param ConfigurationAdapter $configurationAdapter
     * @param PromotionSyncStateRepository $stateRepository
     * @param SpecificPriceRepository $specificPriceRepository
     * @param EventBusAdapter $eventBusAdapter
     * @param int $shopId
     * @param int $shopGroupId
     */
    public function __construct(
        ConfigurationAdapter $configurationAdapter,
        PromotionSyncStateRepository $stateRepository,
        SpecificPriceRepository $specificPriceRepository,
        EventBusAdapter $eventBusAdapter,
        $shopId,
        $shopGroupId
    ) {
        $this->configurationAdapter = $configurationAdapter;
        $this->stateRepository = $stateRepository;
        $this->specificPriceRepository = $specificPriceRepository;
        $this->eventBusAdapter = $eventBusAdapter;
        $this->shopId = (int) $shopId;
        $this->shopGroupId = (int) $shopGroupId;
    }

    /**
     * @param int|null $now
     *
     * @return bool
     */
    public function isCheckDue($now = null)
    {
        try {
            $now = $now === null ? time() : (int) $now;

            return $this->isDue($this->decode($this->stateRepository->get()), $now) && $this->isSyncOn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param int $limit
     * @param int|null $now
     *
     * @return int
     */
    public function syncStartedAndEndedPromotions($limit = self::BACK_OFFICE_LIMIT, $now = null)
    {
        $now = $now === null ? time() : (int) $now;

        try {
            $rawState = $this->stateRepository->get();
            $state = $this->decode($rawState);
            if (!$this->isDue($state, $now) || !$this->isSyncOn()) {
                return 0;
            }

            $state['checked_at'] = $now;
            $claimedState = (string) json_encode($state);
            if (!$this->stateRepository->claim($rawState, $claimedState)) {
                return 0;
            }

            if (!$this->eventBusAdapter->isAvailable()) {
                return 0;
            }

            return $this->run($state, $claimedState, max(1, (int) $limit), $now);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param object|mixed $specificPrice
     *
     * @return bool
     */
    public function collectSpecificPrice($specificPrice)
    {
        try {
            if (!is_object($specificPrice) || !empty($specificPrice->id_cart)) {
                return false;
            }

            if (!empty($specificPrice->id_shop) && (int) $specificPrice->id_shop !== $this->shopId) {
                return false;
            }

            if (!$this->isSyncOn()) {
                return false;
            }

            if (empty($specificPrice->id_product)) {
                $this->collectedShopWideChange = true;
            } else {
                $this->collectedProductIds[(int) $specificPrice->id_product] = true;
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param int|null $now
     *
     * @return int
     */
    public function flushCollectedProducts($now = null)
    {
        $now = $now === null ? time() : (int) $now;

        try {
            $productIds = array_keys($this->collectedProductIds);
            $shopWideChange = $this->collectedShopWideChange;
            $this->collectedProductIds = [];
            $this->collectedShopWideChange = false;

            if ((empty($productIds) && !$shopWideChange) || !$this->isSyncOn() || !$this->eventBusAdapter->isAvailable()) {
                return 0;
            }

            $queued = 0;
            $leftover = [];
            if (!$shopWideChange) {
                $direct = array_slice($productIds, 0, self::BACK_OFFICE_LIMIT);
                $queued = $this->eventBusAdapter->queueProducts($direct, $this->shopId);
                $leftover = $queued > 0 ? array_slice($productIds, self::BACK_OFFICE_LIMIT) : $productIds;
            }

            if (!empty($leftover) || $shopWideChange) {
                $this->persistLeftover($leftover, $shopWideChange, $now);
            }

            return $queued;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @param array{checked_at: int, from: string, to: string, after: int, all: bool, failed: bool, pending: int[]} $state
     * @param string $claimedState
     * @param int $limit
     * @param int $now
     *
     * @return int
     */
    private function run(array $state, $claimedState, $limit, $now)
    {
        $queued = 0;
        $failed = false;

        $drained = array_slice($state['pending'], 0, $limit);
        if (!empty($drained)) {
            $queued = $this->eventBusAdapter->queueProducts($drained, $this->shopId);
            if ($queued > 0) {
                $state['pending'] = array_values(array_diff($state['pending'], $drained));
            } else {
                $failed = true;
                $drained = [];
            }
        }

        if (!$failed) {
            $window = $this->getWindow($state, $now);
            $budget = $limit - count($drained);
            $productIds = [];
            if ($budget > 0) {
                $productIds = $window['all']
                    ? $this->specificPriceRepository->getShopProductIds($this->shopId, $window['after'], $budget + 1)
                    : $this->specificPriceRepository->getProductIdsWithPromotionChange(
                        $this->shopId,
                        $this->shopGroupId,
                        $window['from'],
                        $window['to'],
                        $window['after'],
                        $budget + 1
                    );
            }

            $hasMore = $budget < 1 || count($productIds) > $budget;
            $productIds = array_slice($productIds, 0, max(0, $budget));

            if (!empty($productIds)) {
                $queuedFromWindow = $this->eventBusAdapter->queueProducts($productIds, $this->shopId);
                $failed = $queuedFromWindow < 1;
                $queued += $queuedFromWindow;
            }

            if (!$failed) {
                $state['from'] = $hasMore ? $window['from'] : $window['to'];
                $state['to'] = $hasMore ? $window['to'] : '';
                $state['after'] = $hasMore ? (empty($productIds) ? $window['after'] : (int) end($productIds)) : 0;
                $state['all'] = $hasMore && $window['all'];
            }
        }

        $state['failed'] = $failed;
        $this->saveAfterRun($claimedState, $state, $drained);

        return $queued;
    }

    /**
     * @param array{checked_at: int, from: string, to: string, after: int, all: bool, failed: bool, pending: int[]} $state
     * @param int $now
     *
     * @return array{from: string, to: string, after: int, all: bool}
     */
    private function getWindow(array $state, $now)
    {
        if ($this->isBatchPending($state)) {
            return ['from' => $state['from'], 'to' => $state['to'], 'after' => $state['after'], 'all' => $state['all']];
        }

        $oldestFrom = date(self::DATE_FORMAT, $now - self::FIRST_LOOKBACK);
        $from = $state['from'] > $oldestFrom ? $state['from'] : $oldestFrom;
        $to = date(self::DATE_FORMAT, $now);

        return [
            'from' => $from,
            'to' => $to,
            'after' => 0,
            'all' => $this->specificPriceRepository->hasShopWidePromotionChange($this->shopId, $this->shopGroupId, $from, $to),
        ];
    }

    /**
     * @param string $claimedState
     * @param array{checked_at: int, from: string, to: string, after: int, all: bool, failed: bool, pending: int[]} $state
     * @param int[] $drained
     *
     * @return void
     */
    private function saveAfterRun($claimedState, array $state, array $drained)
    {
        if ($this->stateRepository->claim($claimedState, (string) json_encode($state))) {
            return;
        }

        $fresh = $this->decode($this->stateRepository->getFresh());
        $state['pending'] = array_values(array_unique(array_merge($state['pending'], array_diff($fresh['pending'], $drained))));
        if ($fresh['all'] && !$state['all']) {
            $state['from'] = $fresh['from'];
            $state['to'] = $fresh['to'];
            $state['after'] = $fresh['after'];
            $state['all'] = true;
        }

        $this->stateRepository->save((string) json_encode($state));
    }

    /**
     * @param int[] $productIds
     * @param bool $shopWideChange
     * @param int $now
     *
     * @return void
     */
    private function persistLeftover(array $productIds, $shopWideChange, $now)
    {
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            $rawState = $this->stateRepository->getFresh();
            $state = $this->decode($rawState);
            $state['pending'] = array_values(array_unique(array_merge($state['pending'], array_map('intval', $productIds))));

            if ($shopWideChange || count($state['pending']) > self::MAX_PENDING_PRODUCTS) {
                $state['pending'] = [];
                if (!$this->isBatchPending($state)) {
                    $oldestFrom = date(self::DATE_FORMAT, $now - self::FIRST_LOOKBACK);
                    $state['to'] = date(self::DATE_FORMAT, $now);
                    $state['from'] = $state['from'] > $oldestFrom ? $state['from'] : $oldestFrom;
                    if ($state['from'] >= $state['to']) {
                        $state['from'] = date(self::DATE_FORMAT, $now - 1);
                    }
                }
                $state['all'] = true;
                $state['after'] = 0;
            }

            if ($this->stateRepository->claim($rawState, (string) json_encode($state))) {
                return;
            }
        }
    }

    /**
     * @param array{checked_at: int, from: string, to: string, after: int, all: bool, failed: bool, pending: int[]} $state
     * @param int $now
     *
     * @return bool
     */
    private function isDue(array $state, $now)
    {
        $hasPendingWork = $this->isBatchPending($state) || !empty($state['pending']);
        $interval = $hasPendingWork && !$state['failed'] ? self::PENDING_BATCH_INTERVAL : self::CHECK_INTERVAL;

        return $state['checked_at'] > $now || $now - $state['checked_at'] >= $interval;
    }

    /**
     * @param array{checked_at: int, from: string, to: string, after: int, all: bool, failed: bool, pending: int[]} $state
     *
     * @return bool
     */
    private function isBatchPending(array $state)
    {
        return $state['from'] !== '' && $state['to'] > $state['from'];
    }

    /**
     * @return bool
     */
    private function isSyncOn()
    {
        return (bool) $this->configurationAdapter->get(Config::PS_FACEBOOK_PRODUCT_SYNC_ON);
    }

    /**
     * @param string|false $rawState
     *
     * @return array{checked_at: int, from: string, to: string, after: int, all: bool, failed: bool, pending: int[]}
     */
    private function decode($rawState)
    {
        $state = is_string($rawState) ? json_decode($rawState, true) : [];
        if (!is_array($state)) {
            $state = [];
        }

        return [
            'checked_at' => isset($state['checked_at']) ? (int) $state['checked_at'] : 0,
            'from' => isset($state['from']) ? (string) $state['from'] : '',
            'to' => isset($state['to']) ? (string) $state['to'] : '',
            'after' => isset($state['after']) ? (int) $state['after'] : 0,
            'all' => !empty($state['all']),
            'failed' => !empty($state['failed']),
            'pending' => isset($state['pending']) && is_array($state['pending']) ? array_values(array_map('intval', $state['pending'])) : [],
        ];
    }
}
