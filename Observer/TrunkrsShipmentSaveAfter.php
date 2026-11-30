<?php

namespace Trunkrs\Carrier\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\ShipmentTrackInterfaceFactory;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Trunkrs\Carrier\Model\Carrier\Shipping;
use Trunkrs\Carrier\Helper\Data;

class TrunkrsShipmentSaveAfter implements ObserverInterface
{
    const TRUNKRS_SHIPPING_CODE = 'trunkrsShipping_trunkrsShipping';
    const CARRIER_CODE = 'trunkrsShipping';
    /**
     * @param Data $helper
     */
    public $helper;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var ShipmentTrackInterfaceFactory
     */
    private $trackFactory;

    /**
     * @var ManagerInterface
     */
    protected $messageManager;

    protected $registry;

    /**
     * @param Data $helper
     * @param LoggerInterface $logger
     * @param ManagerInterface $messageManager
     * @param ShipmentTrackInterfaceFactory $trackFactory
     * @param Registry $registry
     */
    public function __construct(
        Data $helper,
        LoggerInterface $logger,
        ManagerInterface $messageManager,
        ShipmentTrackInterfaceFactory $trackFactory,
        Registry $registry
    ) {
        $this->helper = $helper;
        $this->logger = $logger;
        $this->messageManager = $messageManager;
        $this->trackFactory = $trackFactory;
        $this->registry = $registry;
    }

    /**
     * @param Observer $observer
     * @return ManagerInterface|void
     * @throws LocalizedException
     */
    public function execute(Observer $observer)
    {
        $shipment = $observer->getEvent()->getShipment();
        $order = $observer->getEvent()->getShipment()->getOrder();

        $disableAutoShipment = $this->helper->getDisableAutoShipmentCreation();

        /** @var Order $order $shippingName ... */
        $shippingName = $order->getShippingMethod();
        $shippingData = $order->getShippingAddress();
        $orderReference = $order->getIncrementId();

        $intendedDeliveryDate = $order->getTrunkrsDeliveryDate();

        if (!$this->registry->registry('hasShipped')) {
            if ($shippingName === self::TRUNKRS_SHIPPING_CODE && $disableAutoShipment) {
                $this->registry->register('hasShipped', true);

                try {
                    $shipmentBody = [
                        'reference' =>  $orderReference,
                        'recipient' => [
                            'name' =>  $order->getCustomerName(),
                            'email' => $shippingData->getEmail(),
                            'phoneNumber' => $shippingData->getTelephone(),
                            'location' => [
                                'address' => implode(' ', $shippingData->getStreet()),
                                'postalCode' => $shippingData->getPostcode(),
                                'city' => $shippingData->getCity(),
                                'country' => $shippingData->getCountryId()
                            ]
                        ]
                    ];

                    if (!empty($intendedDeliveryDate)) {
                        $shipmentBody['intendedDeliveryDate'] = $intendedDeliveryDate;
                    }

                    // Send the customer's delivery date, but fall back to the first available
                    // slot when Trunkrs no longer accepts that date (e.g. it has passed).
                    [$trunkrsNumber, $labelUrl] = $this->helper->announceShipment($shipmentBody, true);

                    try {
                        $order->setState(Order::STATE_PROCESSING);
                        $order->setStatus('processing');
                        $order->save();

                        $track = $this->trackFactory->create();
                        $track->setCarrierCode(self::CARRIER_CODE);
                        $track->setTitle(Shipping::TRUNKRS);
                        $track->setTrackNumber($trunkrsNumber);

                        $shipment->addTrack($track)
                            ->setShippingAddressId($trunkrsNumber)
                            ->setShippingLabel($this->helper->downloadLabel($labelUrl));

                        $shipment->save();
                    } catch (\Throwable $e) {
                        // The surrounding save rolls back: cancel at Trunkrs so a retry
                        // does not create a second Trunkrs shipment.
                        $this->helper->cancelTrunkrsShipment($trunkrsNumber);
                        throw $e;
                    }
                } catch (\Throwable $e) {
                    $this->logger->critical($e->getMessage());
                    throw new \Magento\Framework\Exception\LocalizedException(
                        __($e->getMessage())
                    );
                }
            }
        }
    }
}
