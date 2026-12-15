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

use PrestaShop\Module\Ps_facebook\Utility\CheckoutUrlUtility;

class Ps_facebookCheckoutModuleFrontController extends ModuleFrontController
{
    /** @var Ps_facebook */
    public $module;

    public function postProcess()
    {
        $parsed = CheckoutUrlUtility::parseProducts(Tools::getValue('products'));

        if ($parsed['hasInvalid']) {
            $this->warning[] = $this->module->l('Some products could not be found, so they were not added to your cart.', 'checkout');
        } elseif (empty($parsed['products'])) {
            $this->warning[] = $this->module->l('No products were sent to your cart. Please choose them again.', 'checkout');
        }

        if (!empty($parsed['products'])) {
            $this->startNewCart();
            foreach ($parsed['products'] as $item) {
                $this->addProduct($item['idProduct'], $item['idProductAttribute'], $item['quantity']);
            }

            CartRule::autoRemoveFromCart($this->context);
            CartRule::autoAddToCart($this->context);
            $this->addCoupon(Tools::getValue('coupon'));
        }

        $this->redirectWithNotifications($this->context->link->getPageLink(
            'cart',
            null,
            $this->context->language->id,
            ['action' => 'show'] + CheckoutUrlUtility::keepTrackingParameters($_GET)
        ));
    }

    private function startNewCart()
    {
        $previousCart = $this->context->cart;

        $cart = new Cart();
        $cart->id_lang = (int) $this->context->language->id;
        $cart->id_currency = (int) $this->context->currency->id;
        $cart->id_guest = (int) $previousCart->id_guest;
        $cart->id_shop_group = (int) $this->context->shop->id_shop_group;
        $cart->id_shop = (int) $this->context->shop->id;
        $cart->id_customer = (int) $previousCart->id_customer;
        $cart->id_address_delivery = (int) $previousCart->id_address_delivery;
        $cart->id_address_invoice = (int) $previousCart->id_address_invoice;
        $cart->secure_key = (string) $this->context->customer->secure_key;
        $cart->add();

        $this->context->cart = $cart;
        $this->context->cookie->__set('id_cart', (int) $cart->id);
        $this->context->cookie->write();
    }

    /**
     * @param int $idProduct
     * @param int $idProductAttribute
     * @param int $quantity
     */
    private function addProduct($idProduct, $idProductAttribute, $quantity)
    {
        $product = new Product($idProduct, false, $this->context->language->id, $this->context->shop->id);

        if (!Validate::isLoadedObject($product) || !$product->isAssociatedToShop()) {
            $this->warning[] = $this->module->l('Some products could not be found, so they were not added to your cart.', 'checkout');
            $this->warning = array_unique($this->warning);

            return;
        }

        $isCombinationValid = $this->isCombinationValid($product, $idProductAttribute);
        $name = Tools::safeOutput(Product::getProductName(
            $idProduct,
            $isCombinationValid && $idProductAttribute ? $idProductAttribute : null,
            $this->context->language->id
        ));

        if (!$product->active
            || !$product->available_for_order
            || !$product->checkAccess((int) $this->context->customer->id)
            || !$isCombinationValid
        ) {
            $this->warning[] = sprintf($this->module->l('%s is no longer available, so it was not added to your cart.', 'checkout'), $name);

            return;
        }

        if (!$product->hasAllRequiredCustomizableFields($this->context)) {
            $this->warning[] = sprintf($this->module->l('%s needs to be personalized first. Open its product page to add it to your cart.', 'checkout'), $name);

            return;
        }

        /** @var bool|int $result */
        $result = $this->context->cart->updateQty($quantity, $idProduct, $idProductAttribute);

        if ($result === -1) {
            $this->warning[] = sprintf($this->module->l('%s was not added to your cart, because the quantity is below the minimum for this product.', 'checkout'), $name);
        } elseif (!$result) {
            $this->warning[] = sprintf($this->module->l('%s is not available in the quantity you chose, so it was not added to your cart.', 'checkout'), $name);
        }
    }

    /**
     * @param int $idProductAttribute
     *
     * @return bool
     */
    private function isCombinationValid(Product $product, $idProductAttribute)
    {
        if (!$idProductAttribute) {
            return !$product->hasAttributes();
        }

        $combination = new Combination($idProductAttribute);

        return Validate::isLoadedObject($combination) && (int) $combination->id_product === (int) $product->id;
    }

    /**
     * @param mixed $code
     */
    private function addCoupon($code)
    {
        $code = is_string($code) ? trim($code) : '';
        if ($code === '') {
            return;
        }

        $cartRule = new CartRule((int) CartRule::getIdByCode($code));
        if (!CartRule::isFeatureActive() || !Validate::isLoadedObject($cartRule)) {
            $this->warning[] = $this->trans('This voucher does not exist.', [], 'Shop.Notifications.Error');

            return;
        }

        $error = $cartRule->checkValidity($this->context);
        if ($error) {
            $this->warning[] = $error;

            return;
        }

        $this->context->cart->addCartRule($cartRule->id);
    }
}
