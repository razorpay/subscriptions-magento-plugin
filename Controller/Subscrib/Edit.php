<?php

namespace Razorpay\Subscription\Controller\Subscrib;

use \Magento\Framework\App\Action\Action;
use \Magento\Framework\View\Result\PageFactory;
use \Magento\Framework\View\Result\Page;
use \Magento\Framework\App\Action\Context;
use \Magento\Framework\Exception\LocalizedException;
use \Magento\Framework\Registry;
use \Razorpay\Subscription\Model\ResourceModel\Subscrib\CollectionFactory as SubscribCollectionFactory;

class Edit extends Action
{
    const REGISTRY_KEY_POST_ID = 'razorpay_subscriptions_id';

    /**
     * Core registry
     * @var Registry
     */
    protected $_coreRegistry;

    /**
     * @var PageFactory
     */
    protected $_resultPageFactory;

    /**
     * @var \Magento\Customer\Model\Session
     */
    protected $customerSession;

    /**
     * @var SubscribCollectionFactory
     */
    protected $subscribCollectionFactory;

    public function __construct(
        Context $context,
        Registry $coreRegistry,
        PageFactory $resultPageFactory,
        \Magento\Customer\Model\Session $customerSession,
        SubscribCollectionFactory $subscribCollectionFactory
    ) {
        parent::__construct($context);
        $this->_coreRegistry = $coreRegistry;
        $this->_resultPageFactory = $resultPageFactory;
        $this->customerSession = $customerSession;
        $this->subscribCollectionFactory = $subscribCollectionFactory;
    }

    /**
     * Saves the blog id to the register and renders the page
     * @return Page
     * @throws LocalizedException
     */
    public function execute()
    {
        if (!$this->customerSession->isLoggedIn()) {
            return $this->_redirect('customer/account/login');
        }

        $subscription = $this->subscribCollectionFactory->create()
            ->addFieldToFilter('subscription_id', (string) $this->_request->getParam('id'))
            ->addFieldToFilter('magento_user_id', (int) $this->customerSession->getCustomerId())
            ->getFirstItem();

        if (!$subscription->getId()) {
            $this->messageManager->addErrorMessage(__('Subscription not found.'));
            return $this->_redirect('razorpaysubscription/customer/index/');
        }

        $this->_coreRegistry->register(self::REGISTRY_KEY_POST_ID, (string) $subscription->getSubscriptionId());
        $resultPage = $this->_resultPageFactory->create();
       
        return $resultPage;
    }
}
