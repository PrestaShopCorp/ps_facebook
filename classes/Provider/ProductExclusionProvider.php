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

namespace PrestaShop\Module\PrestashopFacebook\Provider;

use Exception;
use PrestaShop\Module\PrestashopFacebook\Adapter\ConfigurationAdapter;
use PrestaShop\Module\PrestashopFacebook\Config\Config;
use PrestaShop\Module\PrestashopFacebook\Factory\ApiClientFactoryInterface;

class ProductExclusionProvider
{
    /**
     * @var ConfigurationAdapter
     */
    private $configurationAdapter;

    /**
     * @var ApiClientFactoryInterface
     */
    private $psApiClientFactory;

    public function __construct(
        ConfigurationAdapter $configurationAdapter,
        ApiClientFactoryInterface $psApiClientFactory
    ) {
        $this->configurationAdapter = $configurationAdapter;
        $this->psApiClientFactory = $psApiClientFactory;
    }

    /**
     * @return array
     */
    public function get()
    {
        try {
            $response = $this->psApiClientFactory->createClient()->get($this->getExclusionsRoute());
        } catch (Exception $e) {
            return $this->failure('Failed to get the product exclusions: ' . $e->getMessage());
        }

        if (!$response->isSuccessful()) {
            return $this->failure("Failed to get the product exclusions (HTTP {$response->getStatusCode()})");
        }

        return $this->success($response->getBody());
    }

    /**
     * @param array $categoryIds
     * @param array $productIds
     *
     * @return array
     */
    public function save(array $categoryIds, array $productIds)
    {
        $exclusions = [
            'categoryIds' => self::normalizeIds($categoryIds),
            'productIds' => self::normalizeIds($productIds),
        ];

        try {
            $client = $this->psApiClientFactory->createClient();
            $response = $client->put($this->getExclusionsRoute(), json_encode($exclusions));
        } catch (Exception $e) {
            return $this->failure('Failed to save the product exclusions: ' . $e->getMessage());
        }

        if (!$response->isSuccessful()) {
            return $this->failure("Failed to save the product exclusions (HTTP {$response->getStatusCode()})");
        }

        if ($this->configurationAdapter->get(Config::PS_FACEBOOK_PRODUCT_SYNC_ON)) {
            try {
                $client->post(
                    '/account/' . $this->getExternalBusinessId() . '/start_product_sync',
                    json_encode(['turnOn' => true])
                );
            } catch (Exception $e) {
            }
        }

        $body = $response->getBody();

        return $this->success(is_array($body) && isset($body['categoryIds'], $body['productIds']) ? $body : $exclusions);
    }

    /**
     * @param mixed $ids
     *
     * @return int[]
     */
    public static function normalizeIds($ids)
    {
        if (!is_array($ids)) {
            return [];
        }

        $normalized = [];
        foreach ($ids as $id) {
            if (is_int($id) || (is_float($id) && floor($id) === $id)) {
                $id = (int) $id;
            } elseif (is_string($id) && ctype_digit($id)) {
                $id = (int) $id;
            } else {
                continue;
            }

            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }

        return array_values($normalized);
    }

    /**
     * @param mixed $body
     *
     * @return array
     */
    private function success($body)
    {
        return [
            'success' => true,
            'categoryIds' => self::normalizeIds(isset($body['categoryIds']) ? $body['categoryIds'] : []),
            'productIds' => self::normalizeIds(isset($body['productIds']) ? $body['productIds'] : []),
        ];
    }

    /**
     * @param string $message
     *
     * @return array
     */
    private function failure($message)
    {
        return [
            'success' => false,
            'message' => $message,
        ];
    }

    /**
     * @return string
     */
    private function getExclusionsRoute()
    {
        return '/account/' . $this->getExternalBusinessId() . '/product_exclusions';
    }

    /**
     * @return string
     */
    private function getExternalBusinessId()
    {
        return (string) $this->configurationAdapter->get(Config::PS_FACEBOOK_EXTERNAL_BUSINESS_ID);
    }
}
