<?php

namespace Razorpay\Subscription\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\InfoInterface;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory as TransactionCollectionFactory;
use Razorpay\Api\Api;
use Razorpay\Magento\Model\Config;

/**
 * Class SubscriptionPaymentMethod
 * @package Razorpay\Magento\Model
 * @SuppressWarnings(PHPMD.TooManyFields)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */

class SubscriptionPaymentMethod extends \Magento\Payment\Model\Method\AbstractMethod
{
    const CHANNEL_NAME                  = 'Magento';
    const METHOD_CODE                   = 'razorpay_subscription';
    const CONFIG_MASKED_FIELDS          = 'masked_fields';
    const CURRENCY                      = 'INR';

    /**
     * @var string
     */
    protected $_code                    = self::METHOD_CODE;

    /**
     * @var bool
     */
    protected $_canAuthorize            = true;

    /**
     * @var bool
     */
    protected $_canCapture              = true;

    /**
     * @var bool
     */
    protected $_canRefund               = true;

    /**
     * @var bool
     */
    protected $_canUseInternal          = false;        //Disable module for Magento Admin Order

    /**
     * @var bool
     */
    protected $_canUseCheckout          = true;

    /**
     * @var bool
     */
    protected $_canRefundInvoicePartial = true;

    /**
     * @var array|null
     */
    protected $requestMaskedFields      = null;

    /**
     * @var \Razorpay\Magento\Model\Config
     */
    protected $config;

    /**
     * @var \Magento\Framework\App\RequestInterface
     */
    protected $request;

    /**
     * @var TransactionCollectionFactory
     */
    protected $salesTransactionCollectionFactory;

    /**
     * @var \Magento\Framework\App\ProductMetadataInterface
     */
    protected $productMetaData;

    /**
     * @var \Magento\Directory\Model\RegionFactory
     */
    protected $regionFactory;

    /**
     * @var \Magento\Sales\Api\OrderRepositoryInterface
     */
    protected $orderRepository;

    /**
     * @param \Magento\Framework\Model\Context $context
     * @param \Magento\Framework\Registry $registry
     * @param \Magento\Framework\Api\ExtensionAttributesFactory $extensionFactory
     * @param \Magento\Framework\Api\AttributeValueFactory $customAttributeFactory
     * @param \Magento\Payment\Helper\Data $paymentData
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \Magento\Payment\Model\Method\Logger $logger
     * @param \Razorpay\Magento\Model\Config $config
     * @param \Magento\Framework\App\RequestInterface $request
     * @param TransactionCollectionFactory $salesTransactionCollectionFactory
     * @param \Magento\Framework\App\ProductMetadataInterface $productMetaData
     * @param \Magento\Directory\Model\RegionFactory $regionFactory
     * @param \Magento\Framework\Model\ResourceModel\AbstractResource $resource
     * @param \Magento\Sales\Api\OrderRepositoryInterface $orderRepository
     * @param \Magento\Framework\Data\Collection\AbstractDb $resourceCollection
     * @param array $data
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\Api\ExtensionAttributesFactory $extensionFactory,
        \Magento\Framework\Api\AttributeValueFactory $customAttributeFactory,
        \Magento\Payment\Helper\Data $paymentData,
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        \Magento\Payment\Model\Method\Logger $logger,
        \Razorpay\Magento\Model\Config $config,
        \Magento\Framework\App\RequestInterface $request,
        TransactionCollectionFactory $salesTransactionCollectionFactory,
        \Magento\Framework\App\ProductMetadataInterface $productMetaData,
        \Magento\Directory\Model\RegionFactory $regionFactory,
        \Magento\Sales\Api\OrderRepositoryInterface $orderRepository,
        \Razorpay\Magento\Controller\Payment\Order $order,
        \Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        \Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $registry,
            $extensionFactory,
            $customAttributeFactory,
            $paymentData,
            $scopeConfig,
            $logger,
            $resource,
            $resourceCollection,
            $data
        );
        $this->config = $config;
        $this->request = $request;
        $this->salesTransactionCollectionFactory = $salesTransactionCollectionFactory;
        $this->productMetaData = $productMetaData;
        $this->regionFactory = $regionFactory;
        $this->orderRepository = $orderRepository;

        $this->key_id = $this->config->getConfigData(Config::KEY_PUBLIC_KEY);
        $this->key_secret = $this->config->getConfigData(Config::KEY_PRIVATE_KEY);

        $this->rzp = new Api($this->key_id, $this->key_secret);

        $this->order = $order;

        $this->rzp->setHeader('User-Agent', 'Razorpay/'. $this->getChannel());
    }

    /**
     * Validate data
     *
     * @return \Razorpay\Magento\Model\PaymentMethod
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function validate()
    {
        $info = $this->getInfoInstance();
        if ($info instanceof \Magento\Sales\Model\Order\Payment) {
            $billingCountry = $info->getOrder()->getBillingAddress()->getCountryId();
        } else {
            $billingCountry = $info->getQuote()->getBillingAddress()->getCountryId();
        }

        if (!$this->config->canUseForCountry($billingCountry)) {
            throw new LocalizedException(__('Selected payment type is not allowed for billing country.'));
        }

        return $this;
    }

    /**
     * Authorizes specified amount
     *
     * @param InfoInterface $payment
     * @param string $amount
     * @return $this
     * @throws LocalizedException
     */
    public function authorize(InfoInterface $payment, $amount)
    {
        try
        {
            /** @var \Magento\Sales\Model\Order\Payment $payment */
            $order = $payment->getOrder();
            $orderId = $order->getIncrementId();

            $request = $this->getPostData();

            $isWebhookCall = false;

            //validate RzpOrderamount with quote/order amount before signature
            $orderAmount = (int) (number_format($order->getGrandTotal() * 100, 0, ".", ""));

            if((empty($request) === true) and (isset($_POST['razorpay_signature']) === true))
            {
                //set request data based on redirect flow
                $request['paymentMethod']['additional_data'] = [
                    'rzp_payment_id' => $_POST['razorpay_payment_id'],
                    'rzp_order_id' => $_POST['razorpay_order_id'],
                    'rzp_signature' => $_POST['razorpay_signature']
                ];
            }

            if(empty($request['payload']['payment']['entity']['id']) === false)
            {
                $payment_id = $request['payload']['payment']['entity']['id'];
                $rzp_order_id = $request['payload']['subscription']['entity']['id'];

                $isWebhookCall = true;
                //validate that request is from webhook only
                $this->validateWebhookSignature($request);

                // A valid signature only proves the body was signed with the
                // merchant's webhook secret. It does not prove the payment is
                // real, belongs to this subscription, or was actually paid, so
                // confirm all three against the Razorpay API before approving.
                $this->verifyPaymentForSubscription($payment_id, $rzp_order_id, $orderAmount);
            }
            else
            {
                // Order processing through front-end
                $payment_id = $request['paymentMethod']['additional_data']['rzp_payment_id'];

                $rzp_order_id = $this->order->getOrderId();
                if ($orderAmount !== $this->order->getRazorpayOrderAmount())
                {
                    $rzpOrderAmount = $order->getOrderCurrency()->formatTxt(number_format($this->order->getRazorpayOrderAmount() / 100, 2, ".", ""));

                    throw new LocalizedException(__("Cart order amount = %1 doesn't match with amount paid = %2", $order->getOrderCurrency()->formatTxt($order->getGrandTotal()), $rzpOrderAmount));
                }

                $this->validateSignature([
                    'razorpay_payment_id' => $payment_id,
                    'razorpay_subscription_id' => $rzp_order_id,
                    'razorpay_signature' => $request['paymentMethod']['additional_data']['rzp_signature']
                ]);

            }

            $payment->setStatus(self::STATUS_APPROVED)
                ->setAmountPaid($amount)
                ->setLastTransId($payment_id)
                ->setTransactionId($payment_id)
                ->setIsTransactionClosed(true)
                ->setShouldCloseParentTransaction(true);

            //update the Razorpay payment with corresponding created order ID of this quote ID
            $this->updatePaymentNote($payment_id, $order, $rzp_order_id, $isWebhookCall);
        }
        catch (\Exception $e)
        {
            $this->_logger->critical($e);
            throw new LocalizedException(__('Razorpay Error: %1.', $e->getMessage()));
        }

        return $this;
    }

    /**
     * Capture specified amount with authorization
     *
     * @param InfoInterface $payment
     * @param string $amount
     * @return $this
     */

    public function capture(InfoInterface $payment, $amount)
    {
        //check if payment has been authorized
        if(is_null($payment->getParentTransactionId())) {
            $this->authorize($payment, $amount);
        }

        return $this;
    }

    /**
     * Confirm a webhook-supplied payment against the Razorpay API before the
     * order is approved. A correct signature is not sufficient: it only proves
     * the request was signed, not that the payment exists on this merchant's
     * account, belongs to this subscription, or was actually paid.
     *
     * @param string $paymentId
     * @param string $rzpSubscriptionId
     * @param int    $orderAmount  Magento order total in the smallest unit (paise)
     * @return void
     * @throws LocalizedException
     */
    protected function verifyPaymentForSubscription($paymentId, $rzpSubscriptionId, $orderAmount)
    {
        try
        {
            $rzpPayment = $this->rzp->payment->fetch($paymentId);
        }
        catch (\Exception $e)
        {
            $this->_logger->critical(
                'Razorpay Subscription: webhook payment ' . $paymentId . ' could not be fetched: ' . $e->getMessage()
            );

            throw new LocalizedException(__('The referenced payment could not be verified.'));
        }

        $paidSubscriptionId = isset($rzpPayment['subscription_id']) === true
            ? (string) $rzpPayment['subscription_id']
            : '';

        if ($paidSubscriptionId === '' || $paidSubscriptionId !== (string) $rzpSubscriptionId)
        {
            $this->_logger->critical(
                'Razorpay Subscription: payment ' . $paymentId . ' does not belong to subscription '
                . $rzpSubscriptionId . ' (got ' . $paidSubscriptionId . ').'
            );

            throw new LocalizedException(__('The payment does not belong to this subscription.'));
        }

        $status = isset($rzpPayment['status']) === true
            ? strtolower((string) $rzpPayment['status'])
            : '';

        if (in_array($status, ['authorized', 'captured'], true) === false)
        {
            $this->_logger->critical(
                'Razorpay Subscription: payment ' . $paymentId . ' is not authorized or captured (status ' . $status . ').'
            );

            throw new LocalizedException(__('The payment has not been authorized or captured.'));
        }

        $amountRefunded = isset($rzpPayment['amount_refunded']) === true
            ? (int) $rzpPayment['amount_refunded']
            : 0;

        if ($amountRefunded !== 0)
        {
            $this->_logger->critical(
                'Razorpay Subscription: payment ' . $paymentId . ' has been refunded.'
            );

            throw new LocalizedException(__('The payment has already been refunded.'));
        }

        $paidAmount = isset($rzpPayment['amount']) === true ? (int) $rzpPayment['amount'] : 0;

        // Allow the payment to cover at least the order total; offers/fees can
        // make the captured amount larger, never smaller, for a valid charge.
        if ($paidAmount < (int) $orderAmount)
        {
            $this->_logger->critical(
                'Razorpay Subscription: payment ' . $paymentId . ' amount ' . $paidAmount
                . ' is less than the order total ' . $orderAmount . '.'
            );

            throw new LocalizedException(__('The payment does not cover the order total.'));
        }
    }

    /**
     * Update the payment note with Magento frontend OrderID
     *
     * @param string $razorPayPaymentId
     * @param object $salesOrder
     * @param object $$rzp_order_id
     * @param object $$isWebhookCall
     */
    protected function updatePaymentNote($paymentId, $order, $rzpSubscriptionId, $isWebhookCall)
    {
        /* @var \Magento\Sales\Model\Order $order */

        //update the Razorpay payment with corresponding created order ID of this quote ID
        $this->rzp->payment->fetch($paymentId)->edit(
            array(
                'notes' => array(
                    'merchant_order_id' => $order->getIncrementId(),
                    'merchant_quote_id' => $order->getQuoteId()
                )
            )
        );

        //update orderLink
        $_objectManager  = \Magento\Framework\App\ObjectManager::getInstance();

        $orderLinkCollection = $_objectManager->get('Razorpay\Magento\Model\OrderLink')
            ->getCollection()
            ->addFieldToSelect('entity_id')
            ->addFilter('quote_id', $order->getQuoteId())
            ->addFilter('rzp_order_id', $rzpSubscriptionId)
            ->getFirstItem();

        $orderLink = $orderLinkCollection->getData();

        if (empty($orderLink['entity_id']) === false)
        {
            $orderLinkCollection->setRzpPaymentId($paymentId)
                ->setIncrementOrderId($order->getIncrementId());

            if ($isWebhookCall)
            {
                $orderLinkCollection->setByWebhook(true)->save();
            }
            else
            {
                $orderLinkCollection->setByFrontend(true)->save();
            }
        }

        //Update subscription order details
        $subscriptionCollection = $_objectManager->get('Razorpay\Subscription\Model\Subscriptions')
            ->getCollection()
            ->addFilter('subscription_id', $rzpSubscriptionId)
            ->getFirstItem()
            ;
        $subscriptionData = $subscriptionCollection->getData();

        if (!empty($subscriptionData)) {

            $subscriptionOrderMapping = $_objectManager->create('Razorpay\Subscription\Model\SubscriptionsOrderMapping');
            $subscriptionOrderMapping->setSubscriptionEntityId($subscriptionData["entity_id"])
                ->setIncrementOrderId($order->getIncrementId())
                ->setRzpPaymentId($paymentId);

            $productId = "";
            foreach ($order->getItems() as $item){
                /* @var \Magento\Quote\Model\Quote\Item $item */
                $productId = $item->getProduct()->getId();
            }

            if ($isWebhookCall)
            {
                $subscriptionOrderMapping->setByWebhook(true);
            }
            else
            {
                $subscriptionOrderMapping->setByFrontend(true);
                $productObject  = $_objectManager->get('Magento\Catalog\Model\Product')->load($productId);
                if($productObject){
                    /* @var Magento\Catalog\Model\Product $productObject */
                    if($productObject->getRazorpaySubscriptionTrial()){
                        $subscriptionOrderMapping->setIsTrialOrder(true);
                    }
                }
            }
            $subscriptionOrderMapping->save();

            //Update Subscription details after payment of order
            $subscriptionDetailsObject  = $this->rzp->subscription->fetch($rzpSubscriptionId);
            $subscriptionCollection
                ->setStatus($subscriptionDetailsObject->status)
                ->setTotalCount($subscriptionDetailsObject->total_count)
                ->setAuthAttempts($subscriptionDetailsObject->auth_attempts)
                ->setPaidCount($subscriptionDetailsObject->paid_count)
                ->setRemainingCount($subscriptionDetailsObject->remaining_count)
                ->setStartAt(date("Y-m-d h:i:sa", $subscriptionDetailsObject->start_at))
                ->setEndAt(date("Y-m-d h:i:sa", $subscriptionDetailsObject->end_at))
                ->setSubscriptionCreatedAt(date("Y-m-d h:i:sa", $subscriptionDetailsObject->created_at))
                ->setNextChargeAt(date("Y-m-d h:i:sa", $subscriptionDetailsObject->charge_at))
                ->save();

        }
    }

    protected function validateSignature($request)
    {
        $attributes = array(
            'razorpay_payment_id' => $request['razorpay_payment_id'],
            'razorpay_subscription_id'   => $request['razorpay_subscription_id'],
            'razorpay_signature'  => $request['razorpay_signature'],
        );

        $this->rzp->utility->verifyPaymentSignature($attributes);
    }

    /**
     * [validateWebhookSignature Used in case of webhook request for payment auth]
     *
     * Fails closed. An unset webhook secret would sign/verify with an empty HMAC
     * key, so anyone could compute a matching signature (Strix #17830). A missing
     * signature header is treated the same way. This mirrors the guard in the base
     * module's webhook controller (razorpay-magento Controller/Payment/Webhook.php).
     *
     * @param  array  $post
     * @return void
     * @throws LocalizedException
     */
    public  function validateWebhookSignature(array $post)
    {
        $webhookSecret = $this->config->getWebhookSecret();

        // Never verify against an empty key: hash_hmac(payload, '') is computable
        // by anyone, so a missing secret is an open door, not a weaker one.
        if (empty($webhookSecret) === true)
        {
            $this->_logger->critical(
                'Razorpay Subscription: refusing webhook verification, webhook secret is not configured.'
            );

            throw new LocalizedException(__('Webhook secret is not configured.'));
        }

        $signature = isset($_SERVER['HTTP_X_RAZORPAY_SIGNATURE']) === true
            ? (string) $_SERVER['HTTP_X_RAZORPAY_SIGNATURE']
            : '';

        if ($signature === '')
        {
            $this->_logger->critical(
                'Razorpay Subscription: refusing webhook verification, no X-Razorpay-Signature header.'
            );

            throw new LocalizedException(__('Webhook signature is missing.'));
        }

        // Verify the raw body, not json_encode($post). Re-encoding is not
        // byte-identical: "/" becomes "\/", "{}" becomes "[]", non-ASCII becomes
        // \uXXXX. A subscription.charged body carries short_url, so a digest over
        // the re-encoded copy can never match. The parent controller and 3.x's
        // PaymentMethod both sign the raw body too.
        $rawBody = file_get_contents('php://input');

        if ($rawBody === false || $rawBody === '')
        {
            $this->_logger->critical(
                'Razorpay Subscription: refusing webhook verification, empty request body.'
            );

            throw new LocalizedException(__('Webhook payload is missing.'));
        }

        $this->rzp->utility->verifyWebhookSignature($rawBody, $signature, $webhookSecret);
    }

    protected function getPostData()
    {
        $request = file_get_contents('php://input');

        return json_decode($request, true);
    }

    /**
     * Format param "channel" for transaction
     *
     * @return string
     */
    protected function getChannel()
    {
        $edition = $this->productMetaData->getEdition();
        $version = $this->productMetaData->getVersion();
        return self::CHANNEL_NAME . ' ' . $edition . ' ' . $version;
    }

    /**
     * Retrieve information from payment configuration
     *
     * @param string $field
     * @param int|string|null|\Magento\Store\Model\Store $storeId
     *
     * @return mixed
     */
    public function getConfigData($field, $storeId = null)
    {
        if ('order_place_redirect_url' === $field) {
            return $this->getOrderPlaceRedirectUrl();
        }
        return $this->config->getConfigData($field, $storeId);
    }

    /**
     * Get the amount paid from RZP
     *
     * @param string $paymentId
     */
    public function getAmountPaid($paymentId)
    {
        $payment = $this->rzp->payment->fetch($paymentId);

        return $payment->amount;
    }
}
