<?php

namespace PrestaShop\Module\PrestashopFacebook\Tests\Unit\Mock;

use PrestaShop\Module\PrestashopFacebook\Repository\PromotionSyncStateRepository;

class PromotionSyncStateRepositoryMock extends PromotionSyncStateRepository
{
    /**
     * @var string|false
     */
    public $stored = false;

    /**
     * @var string|false
     */
    public $cached = false;

    /**
     * @var string[]
     */
    public $history = [];

    public function __construct()
    {
    }

    public function get()
    {
        return $this->cached;
    }

    public function getFresh()
    {
        return $this->stored;
    }

    public function save($value)
    {
        $this->stored = $this->cached = $this->history[] = $value;

        return true;
    }

    public function claim($expectedValue, $value)
    {
        if ($expectedValue !== $this->stored) {
            return false;
        }

        return $this->save($value);
    }

    public function set(array $state)
    {
        $this->stored = $this->cached = json_encode($state);
    }

    public function changedByAnotherRequest(array $state)
    {
        $this->stored = json_encode($state);
    }

    public function state()
    {
        return json_decode((string) $this->stored, true);
    }
}
