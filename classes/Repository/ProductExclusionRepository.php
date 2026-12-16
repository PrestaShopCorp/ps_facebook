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

namespace PrestaShop\Module\PrestashopFacebook\Repository;

use Db;
use DbQuery;

class ProductExclusionRepository
{
    public const PRODUCTS_PER_PAGE = 50;

    /**
     * @param int $shopId
     * @param int $langId
     *
     * @return array
     *
     * @throws \PrestaShopDatabaseException
     */
    public function getCategories($shopId, $langId)
    {
        $root = $this->getRootCategory($shopId);
        if (!$root) {
            return [];
        }
        $rootId = (int) $root['id_category'];

        $sql = new DbQuery();
        $sql->select('c.id_category, c.id_parent, cl.name');
        $sql->from('category', 'c');
        $sql->innerJoin('category_shop', 'cs', 'cs.id_category = c.id_category AND cs.id_shop = ' . (int) $shopId);
        $sql->leftJoin(
            'category_lang',
            'cl',
            'cl.id_category = c.id_category AND cl.id_lang = ' . (int) $langId . ' AND cl.id_shop = ' . (int) $shopId
        );
        $sql->where('c.nleft >= ' . (int) $root['nleft'] . ' AND c.nright <= ' . (int) $root['nright']);
        $sql->where('c.active = 1 OR c.id_category = ' . $rootId);
        $sql->orderBy('c.nleft ASC');

        $rows = Db::getInstance()->executeS($sql);
        if (!$rows) {
            return [];
        }

        $productCounts = $this->getProductCountsByCategory($shopId);
        $kept = [];
        $categories = [];
        foreach ($rows as $row) {
            $id = (int) $row['id_category'];
            $parent = (int) $row['id_parent'];
            if ($id !== $rootId && !isset($kept[$parent])) {
                continue;
            }
            $kept[$id] = true;
            $categories[] = [
                'id' => $id,
                'parent' => $parent,
                'name' => (string) $row['name'],
                'products' => isset($productCounts[$id]) ? $productCounts[$id] : 0,
            ];
        }

        return $categories;
    }

    /**
     * @param int $shopId
     * @param int $langId
     * @param int $page
     * @param array $filters
     * @param array $excluded
     *
     * @return array
     *
     * @throws \PrestaShopDatabaseException
     */
    public function getProducts($shopId, $langId, $page, array $filters, array $excluded)
    {
        $sql = $this->getProductQuery($shopId, $langId, $filters);
        $sql->select('p.id_product, pl.name, p.reference, ps.id_category_default, cl.name AS category_name');

        $excludedCondition = $this->getExcludedCondition($excluded);
        if ($excludedCondition !== null) {
            $sql->orderBy('CASE WHEN ' . $excludedCondition . ' THEN 0 ELSE 1 END ASC');
        }
        $sql->orderBy('p.id_product ASC');
        $sql->limit(self::PRODUCTS_PER_PAGE, (max(1, (int) $page) - 1) * self::PRODUCTS_PER_PAGE);

        $rows = Db::getInstance()->executeS($sql);
        if (!$rows) {
            return [];
        }

        $products = [];
        foreach ($rows as $row) {
            $products[] = [
                'id' => (int) $row['id_product'],
                'name' => (string) $row['name'],
                'reference' => (string) $row['reference'],
                'categoryId' => (int) $row['id_category_default'],
                'category' => (string) $row['category_name'],
            ];
        }

        return $products;
    }

    /**
     * @param int $shopId
     * @param int $langId
     * @param array $filters
     *
     * @return int
     */
    public function countProducts($shopId, $langId, array $filters)
    {
        $sql = $this->getProductQuery($shopId, $langId, $filters);
        $sql->select('COUNT(*)');

        return (int) Db::getInstance()->getValue($sql);
    }

    /**
     * @param int $shopId
     * @param int $langId
     * @param array $filters
     * @param int|null $categoryId
     * @param int[]|null $productIds
     *
     * @return array<int, int>
     *
     * @throws \PrestaShopDatabaseException
     */
    public function getProductMainCategories($shopId, $langId, array $filters, $categoryId = null, $productIds = null)
    {
        if ($categoryId !== null) {
            $sql = $this->getProductQuery($shopId, $langId, []);
            $sql->where('ps.id_category_default = ' . (int) $categoryId);
        } elseif ($productIds !== null) {
            $productIds = $this->toIntList($productIds);
            if (!$productIds) {
                return [];
            }
            $sql = $this->getProductQuery($shopId, $langId, []);
            $sql->where('p.id_product IN (' . implode(',', $productIds) . ')');
        } else {
            $sql = $this->getProductQuery($shopId, $langId, $filters);
        }
        $sql->select('p.id_product, ps.id_category_default');
        $sql->orderBy('p.id_product ASC');

        $categories = [];
        foreach (Db::getInstance()->executeS($sql) ?: [] as $row) {
            $categories[(int) $row['id_product']] = (int) $row['id_category_default'];
        }

        return $categories;
    }

    /**
     * @param int $shopId
     *
     * @return array|false
     */
    private function getRootCategory($shopId)
    {
        $sql = new DbQuery();
        $sql->select('c.id_category, c.nleft, c.nright');
        $sql->from('shop', 's');
        $sql->innerJoin('category', 'c', 'c.id_category = s.id_category');
        $sql->where('s.id_shop = ' . (int) $shopId);

        return Db::getInstance()->getRow($sql);
    }

    /**
     * @param int $shopId
     *
     * @return array<int, int>
     *
     * @throws \PrestaShopDatabaseException
     */
    private function getProductCountsByCategory($shopId)
    {
        $sql = new DbQuery();
        $sql->select('ps.id_category_default, COUNT(*) AS products');
        $sql->from('product_shop', 'ps');
        $sql->where('ps.id_shop = ' . (int) $shopId);
        $sql->where('ps.active = 1');
        $sql->groupBy('ps.id_category_default');

        $counts = [];
        foreach (Db::getInstance()->executeS($sql) ?: [] as $row) {
            $counts[(int) $row['id_category_default']] = (int) $row['products'];
        }

        return $counts;
    }

    /**
     * @param int $shopId
     * @param int $langId
     * @param array $filters
     *
     * @return DbQuery
     */
    private function getProductQuery($shopId, $langId, array $filters)
    {
        $sql = new DbQuery();
        $sql->from('product', 'p');
        $sql->innerJoin('product_shop', 'ps', 'ps.id_product = p.id_product AND ps.id_shop = ' . (int) $shopId);
        $sql->leftJoin(
            'product_lang',
            'pl',
            'pl.id_product = p.id_product AND pl.id_lang = ' . (int) $langId . ' AND pl.id_shop = ' . (int) $shopId
        );
        $sql->leftJoin(
            'category_lang',
            'cl',
            'cl.id_category = ps.id_category_default AND cl.id_lang = ' . (int) $langId . ' AND cl.id_shop = ' . (int) $shopId
        );
        $sql->where('ps.active = 1');

        $id = isset($filters['id']) && is_scalar($filters['id']) ? trim((string) $filters['id']) : '';
        if ($id !== '') {
            $sql->where(ctype_digit($id) ? 'p.id_product = ' . (int) $id : '1 = 0');
        }

        $columns = [
            'name' => 'pl.name',
            'reference' => 'p.reference',
            'category' => 'cl.name',
        ];
        foreach ($columns as $filter => $column) {
            $term = isset($filters[$filter]) && is_scalar($filters[$filter]) ? trim((string) $filters[$filter]) : '';
            if ($term !== '') {
                $sql->where($column . ' LIKE \'%' . pSQL(addcslashes($term, '%_\\'), true) . '%\'');
            }
        }

        return $sql;
    }

    /**
     * @param array $excluded
     *
     * @return string|null
     *
     * @throws \PrestaShopDatabaseException
     */
    private function getExcludedCondition(array $excluded)
    {
        $conditions = [];

        $productIds = $this->toIntList(isset($excluded['productIds']) ? $excluded['productIds'] : []);
        if ($productIds) {
            $conditions[] = 'p.id_product IN (' . implode(',', $productIds) . ')';
        }

        $categoryIds = $this->getSubtreeCategoryIds(
            $this->toIntList(isset($excluded['categoryIds']) ? $excluded['categoryIds'] : [])
        );
        if ($categoryIds) {
            $conditions[] = 'ps.id_category_default IN (' . implode(',', $categoryIds) . ')';
        }

        return $conditions ? '(' . implode(' OR ', $conditions) . ')' : null;
    }

    /**
     * @param int[] $categoryIds
     *
     * @return int[]
     *
     * @throws \PrestaShopDatabaseException
     */
    private function getSubtreeCategoryIds(array $categoryIds)
    {
        if (!$categoryIds) {
            return [];
        }

        $sql = new DbQuery();
        $sql->select('DISTINCT d.id_category');
        $sql->from('category', 'x');
        $sql->innerJoin('category', 'd', 'd.nleft >= x.nleft AND d.nright <= x.nright');
        $sql->where('x.id_category IN (' . implode(',', $categoryIds) . ')');

        $rows = Db::getInstance()->executeS($sql);
        if (!$rows) {
            return [];
        }

        return array_map('intval', array_column($rows, 'id_category'));
    }

    /**
     * @param mixed $ids
     *
     * @return int[]
     */
    private function toIntList($ids)
    {
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        })));
    }
}
