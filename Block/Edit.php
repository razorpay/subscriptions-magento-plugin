<?php

namespace Razorpay\Subscription\Block;

use \Magento\Framework\Exception\LocalizedException;
use \Magento\Framework\View\Element\Template;
use \Magento\Framework\View\Element\Template\Context;
use \Magento\Framework\Registry;
use \Razorpay\Subscription\Model\Subscrib;
use \Razorpay\Subscription\Model\SubscribFactory;
use \Razorpay\Subscription\Controller\Subscrib\Edit as EditAction;

use \Razorpay\Subscription\Model\ResourceModel\Subscrib\CollectionFactory as SubscribCollectionFactory;
use \Razorpay\Subscription\Model\ResourceModel\Plans\CollectionFactory as PlanCollectionFactory;

class Edit extends Template
{
    use SubscriptionOwnership;

    /**
     * Core registry
     * @var Registry
     */
    protected $_coreRegistry;

    /**
     * Subscrib
     * @var null|Subscrib
     */
    protected $_subscrib = null;

    /**
     * SubscribCollectionFactory
     * @var null|SubscribFactory
     */
    protected $_planCollectionFactory = null;

    protected $_subscribCollectionFactory = null;

    /**
     * @var Subscription
     */
    private $_subscription;
   
    protected $_resource;

    /**
     * @var \Magento\Customer\Model\Session
     */
    protected $customerSession;

    /**
     * @var \Magento\Framework\App\State
     */
    protected $_appState;

    public function __construct(
        Context $context,
        Registry $coreRegistry,
        PlanCollectionFactory $planCollectionFactory,
        SubscribCollectionFactory $subscribCollectionFactory,
        \Magento\Framework\App\ResourceConnection $Resource,
        \Razorpay\Subscription\Helper\Subscription $subscription,
        \Magento\Customer\Model\Session $customerSession,
        \Magento\Framework\App\State $appState,
        array $data = []
    ) {
        $this->_coreRegistry = $coreRegistry;
        $this->_planCollectionFactory = $planCollectionFactory;
        $this->_subscribCollectionFactory = $subscribCollectionFactory;
        $this->_resource = $Resource;
        $this->_subscription = $subscription;
        $this->customerSession = $customerSession;
        $this->_appState = $appState;
        parent::__construct($context, $data);
    }

    /**
     * fetch current plan
     * @return array
     */
    public function getCurrentPlan()
    {
        $planArr = $this->getSubscription();
        if (empty($planArr['plan_entity_id'])) {
            return [];
        }

        $planCollection = $this->_planCollectionFactory->create();
        $second_table_name = $this->_resource->getTableName('razorpay_subscriptions');

        $planCollection->getSelect()->joinLeft(array('second' => $second_table_name),
                                               'main_table.entity_id = second.plan_entity_id');
        
        $planCollection->addFieldToFilter('main_table.entity_id', $planArr['plan_entity_id']);
        $planCollection->addFieldToFilter('second.subscription_id',$this->getSubscriptionId());
        $singleData= $planCollection->getFirstItem();
        $data = $singleData->getData();
        return $data; 
    }

    /**
     * fetch all plans
     * @return array
     */
    public function getPlans($productId)
    {
        $planCollection = $this->_planCollectionFactory->create();
        $planCollection->addFieldToFilter('magento_product_id', $productId);
        $data = $planCollection->getData();
        return $data; 

    }

    /**
     * Retrieves the entity id from the registry
     * @return int
     */
    public function getSubscriptionId()
    {
        return (string) $this->_coreRegistry->registry(
            EditAction::REGISTRY_KEY_POST_ID
        );
    }

    /**
     * Retrieves the subscription Id
     * @return string
     */
    public function getSubscription()
    {
        $subscribCollection = $this->_subscribCollectionFactory->create();
        $subscribCollection->addFieldToFilter('subscription_id', $this->getSubscriptionId());
        $this->applyCustomerOwnershipFilter($subscribCollection);
        $singleData = $subscribCollection->getFirstItem();
        $data = $singleData->getData();
        return $data;
    }

    /**
     * Return the Url for saving.
     *
     * @return string
     */
    public function getSaveUrl()
    {
        return $this->_urlBuilder->getUrl(
            'razorpaysubscription/subscrib/formPost',
            ['_secure' => true, 'id' => $this->getSubscriptionId()]
        );
    }

    public function pendingUpdate()
    {
        $subscription = $this->getSubscription();
        if (empty($subscription['subscription_id'])) {
            return [];
        }

        $_objectManager = \Magento\Framework\App\ObjectManager::getInstance();
        $self = $_objectManager->create('Razorpay\Subscription\Model\SubscriptionPaymentMethod');
        $subscriptionInvoices = $this->_subscription->pendingUpdate($subscription['subscription_id'], $self->rzp);
        return $subscriptionInvoices;
    }
}
