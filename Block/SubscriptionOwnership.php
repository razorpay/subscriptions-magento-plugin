<?php

namespace Razorpay\Subscription\Block;

use \Magento\Framework\App\Area;
use \Magento\Framework\Exception\LocalizedException;
use \Razorpay\Subscription\Model\ResourceModel\Subscrib\Collection as SubscribCollection;

/**
 * Customer-ownership filtering shared by the subscription blocks.
 *
 * The adminhtml subscription view reuses the storefront block classes, and the
 * adminhtml area has no customer session. The filter must therefore only run
 * for storefront requests; otherwise the cast customer id is 0 and the admin
 * pages render empty.
 */
trait SubscriptionOwnership
{
    /**
     * Restricts a subscriptions collection to the logged-in storefront customer.
     *
     * @param SubscribCollection $collection
     * @return SubscribCollection
     */
    protected function applyCustomerOwnershipFilter(SubscribCollection $collection)
    {
        if ($this->resolveAreaCode() !== Area::AREA_ADMINHTML) {
            $collection->addFieldToFilter(
                'main_table.magento_user_id',
                (int) $this->customerSession->getCustomerId()
            );
        }

        return $collection;
    }

    /**
     * Returns the current area code, or null when no area has been set.
     *
     * @return string|null
     */
    private function resolveAreaCode()
    {
        try {
            return $this->_appState->getAreaCode();
        } catch (LocalizedException $e) {
            return null;
        }
    }
}
