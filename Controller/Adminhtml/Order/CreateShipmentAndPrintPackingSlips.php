<?php

namespace Trunkrs\Carrier\Controller\Adminhtml\Order;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\DB\TransactionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NotFoundException;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Model\Convert\Order;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\ResourceModel\Order\Shipment\CollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Shipping\Model\Shipping\LabelGenerator;
use Magento\Ui\Component\MassAction\Filter;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Psr\Log\LoggerInterface;
use setasign\Fpdi\PdfParser\PdfParserException;
use Trunkrs\Carrier\Controller\Adminhtml\LabelAbstract;
use Trunkrs\Carrier\Controller\Adminhtml\PdfDownload as GetPdf;
use Trunkrs\Carrier\Helper\Data;
use Trunkrs\Carrier\Service\Shipment\Labelling\GetLabels;
use Trunkrs\Carrier\Service\Shipment\Packingslip\GetPackingslip;

class CreateShipmentAndPrintPackingSlips extends LabelAbstract implements HttpPostActionInterface
{
    /**
     * Creates shipments, registers them with Trunkrs and returns packing slips.
     * Requires its own ACL resource; POST only.
     */
    const ADMIN_RESOURCE = 'Trunkrs_Carrier::create_shipment';

    /**
     * @var array
     */
    protected $orderIds = [];
    /**
     * @param Data $helper
     */
    public $helper;
    /**
     * @var Order
     */
    protected $convertOrder;
    /**
     * @var OrderCollectionFactory
     */
    protected $orderCollectionFactory;
    /**
     * @var LabelGenerator
     */
    protected $labelGenerator;
    /**
     * @var FileFactory
     */
    protected $fileFactory;
    /**
     * @var LoggerInterface
     */
    protected $logger;
    /**
     * @var CollectionFactory
     */
    protected $collectionFactory;
    /**
     * @var SearchCriteriaBuilder
     */
    protected $searchCriteriaBuilder;
    /**
     * @var Filter
     */
    private $filter;
    /**
     * @var ShipmentRepositoryInterface
     */
    private $shipmentRepository;

    /**
     * @var TransactionFactory
     */
    private $transactionFactory;

    /**
     * @param Context $context
     * @param Data $helper
     * @param Order $convertOrder
     * @param GetLabels $getLabels
     * @param GetPdf $getPdf
     * @param GetPackingslip $getPackingSlip
     * @param CollectionFactory $collectionFactory
     * @param OrderCollectionFactory $orderCollectionFactory
     * @param FileFactory $fileFactory
     * @param LabelGenerator $labelGenerator
     * @param ShipmentRepositoryInterface $shipmentRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param LoggerInterface $logger
     * @param Filter $filter
     * @param TransactionFactory $transactionFactory
     */
    public function __construct(
        Context $context,
        Data $helper,
        Order $convertOrder,
        GetLabels $getLabels,
        GetPdf $getPdf,
        GetPackingslip $getPackingSlip,
        CollectionFactory $collectionFactory,
        OrderCollectionFactory $orderCollectionFactory,
        FileFactory $fileFactory,
        LabelGenerator $labelGenerator,
        ShipmentRepositoryInterface $shipmentRepository,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        LoggerInterface $logger,
        Filter $filter,
        TransactionFactory $transactionFactory
    ) {
        $this->helper = $helper;
        $this->convertOrder = $convertOrder;
        $this->collectionFactory = $collectionFactory;
        $this->orderCollectionFactory = $orderCollectionFactory;
        $this->fileFactory = $fileFactory;
        $this->labelGenerator = $labelGenerator;
        $this->shipmentRepository = $shipmentRepository;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->logger = $logger;
        $this->filter = $filter;
        $this->transactionFactory = $transactionFactory;
        parent::__construct($context, $getLabels, $getPdf, $getPackingSlip);
    }

    /**
     * @return ResponseInterface|null
     * @throws NotFoundException|PdfParserException|\Zend_Pdf_Exception|LocalizedException
     */
    public function execute()
    {
        $collection = $this->orderCollectionFactory->create();

        try {
            $collection = $this->filter->getCollection($collection);
        } catch (LocalizedException $exception) {
            $this->messageManager->addWarningMessage($exception->getMessage());
            return null;
        }

        foreach ($collection as $order) {
            $trunkrsShipment = $order->getShippingMethod() === self::TRUNKRS_SHIPPING_CODE;
            if($trunkrsShipment) {
                $this->orderIds[] = $order->getId();
                try {
                    $this->handleShipmentDataFromOrder($order);
                } catch (\Throwable $exception) {
                    // One failing order (e.g. an address Trunkrs rejects) must not stop the others.
                    $this->logger->critical($exception);
                    $this->messageManager->addErrorMessage(
                        __('Order %1: %2', $order->getIncrementId(), $exception->getMessage())
                    );
                }
            }
        }

        if (empty($this->orderIds) || empty($this->labels)) {
            $this->messageManager->addErrorMessage(
                __('No document generated. Selected order/s not for Trunkrs.')
            );
            return $this->_redirect($this->_redirect->getRefererUrl());
        }

        return $this->getPdf->get($this->labels, self::TRUNKRS_LABEL_IN_PACKINGSLIPS);
    }

    /**
     * @param $order
     * @return void
     * @throws NotFoundException|PdfParserException|\Zend_Pdf_Exception
     * @throws LocalizedException
     */
    private function handleShipmentDataFromOrder($order)
    {
        $shipments = $this->getShipmentDataByOrderId($order->getId());

        if (!$shipments) {
            // create Trunkrs shipment
            // check whether an order can be shipped or not
            if ($order->canShip()) {
                $shippingName = $order->getShippingMethod();
                if ($shippingName === self::TRUNKRS_SHIPPING_CODE) {
                    $shipments = $this->createShipment($order);
                }
            }
        }

        $this->loadLabels($shipments);
    }

    /**
     * @param $order
     * @return Shipment
     * @throws LocalizedException
     */
    private function createShipment($order)
    {
        $orderShipment = $this->convertOrder->toShipment($order);
        foreach ($order->getAllItems() as $orderItem) {
            // Check virtual if item has qty and not virtual type
            if (!$orderItem->getQtyToShip() || $orderItem->getIsVirtual()) {
                continue;
            }

            $qty = $orderItem->getQtyToShip();
            $shipmentItem = $this->convertOrder->itemToShipmentItem($orderItem)->setQty($qty);

            $orderShipment->addItem($shipmentItem);
        }

        $orderShipment->register();

        $orderShipment->getOrder()->setState(\Magento\Sales\Model\Order::STATE_PROCESSING);
        $orderShipment->getOrder()->setStatus('processing');

        // Save shipment and order and register with Trunkrs in one transaction: if Trunkrs
        // rejects the shipment (e.g. the address), everything rolls back, instead of leaving
        // an order marked as shipped without a shipment, or a shipment without a Trunkrs track.
        // (With automatic creation off, TrunkrsShipmentSaveAfter registers during the save;
        // sendTrunkrsShipment then sees the track and does nothing.)
        // Use the resource model's transaction methods, so Magento's commit callbacks
        // (*_save_commit_after events) still run after the final commit.
        $resource = $orderShipment->getResource();
        $startLevel = $resource->getConnection()->getTransactionLevel();
        $resource->beginTransaction();
        try {
            $this->transactionFactory->create()
                ->addObject($orderShipment)
                ->addObject($orderShipment->getOrder())
                ->save();

            $this->helper->sendTrunkrsShipment($order, $orderShipment);

            $resource->commit();
        } catch (\Throwable $exception) {
            // A PHP Error can skip the inner rollbacks: unwind our levels, so the next
            // order in the mass action starts with a clean connection.
            while ($resource->getConnection()->getTransactionLevel() > $startLevel) {
                $resource->rollBack();
            }

            // Nothing was saved in Magento. If the shipment was already registered with
            // Trunkrs (e.g. another module failed later in the save), cancel it there too,
            // so a retry does not create a second Trunkrs shipment.
            foreach ($orderShipment->getAllTracks() as $track) {
                if ($track->getCarrierCode() === Data::CARRIER_CODE && $track->getTrackNumber()) {
                    $this->helper->cancelTrunkrsShipment((string)$track->getTrackNumber());
                }
            }
            throw $exception;
        }

        return $orderShipment;
    }

    /**
     * Shipment by Order id
     *
     * @param $orderId
     * @return ShipmentInterface[]|null
     */
    public function getShipmentDataByOrderId($orderId)
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('order_id', $orderId)->create();
        try {
            $shipments = $this->shipmentRepository->getList($searchCriteria);
            $shipmentRecords = $shipments->getItems();
        } catch (\Exception $exception)  {
            $this->logger->critical($exception->getMessage());
            $shipmentRecords = null;
        }
        return $shipmentRecords;
    }

    /**
     * Handle loading shipments
     * @param $shipments
     * @return void
     * @throws NotFoundException|PdfParserException|\Zend_Pdf_Exception
     */
    private function loadLabels($shipments)
    {
        if (!is_array($shipments)) {
            $this->loadLabel($shipments);
            return;
        }

        foreach ($shipments as $shipment) {
            $this->loadLabel($shipment);
        }

    }

    /**
     * @param $shipment
     * @return void
     * @throws NotFoundException|\Zend_Pdf_Exception|PdfParserException
     */
    private function loadLabel($shipment)
    {
        $this->setPackingslip($shipment->getId());
    }
}
