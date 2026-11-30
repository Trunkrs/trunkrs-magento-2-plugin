<?php

namespace Trunkrs\Carrier\Helper;

use DateTime;
use DateTimeZone;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\ShipmentTrackInterfaceFactory;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;
use Trunkrs\Carrier\Model\Carrier\Shipping;

class Data extends AbstractHelper
{
    /**
     * Trunkrs numbers cancelled in this request, so each is cancelled only once.
     *
     * @var bool[]
     */
    private $cancelledShipments = [];

    const CARRIER_CODE = 'trunkrsShipping';

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;
    /**
     * @var ShipmentTrackInterfaceFactory
     */
    private $trackFactory;
    /**
     * @var LoggerInterface
     */
    protected $logger;

    public function __construct(
        Context $context,
        ScopeConfigInterface $scopeConfig,
        ShipmentTrackInterfaceFactory $trackFactory,
        LoggerInterface $logger
    )
    {
        $this->scopeConfig = $scopeConfig;
        $this->trackFactory = $trackFactory;
        $this->logger = $logger;
        parent::__construct($context);
    }

    /**
     * @param string $fields
     * @return bool|string
     */
    private function getConfigData(string $fields)
    {
        if (empty($fields)) {
            return false;
        }
        return $this->scopeConfig->getValue(
            'carriers/' . $this::CARRIER_CODE . '/' .$fields,
            ScopeInterface::SCOPE_STORE,
        );
    }

    /**
     * Reflects whether the plugin has been configured.
     * @return bool Value reflecting config status
     */
    public function getIsConfigured(): bool
    {
        return !($this->getConfigData('is_configured') !== '1');
    }

    /**
     * Retrieves the access token
     * @return string|null The access token
     */
    public function getAccessToken()
    {
        return $this->getConfigData('access_token') ?? null;
    }

    /**
     * Retrieves shipment creation endpoint
     * @return string
     */
    public function getCreateShipmentEndpoint(): string
    {
        return $this->getConfigData('shipping_endpoint');
    }

    /**
     * Retrieves shipment cancellation endpoint
     * @return string
     */
    public function getCancelShipmentEndpoint(): string
    {
        return $this->getConfigData('shipping_endpoint');
    }

    /**
     * Retrieves the integration details
     * @return string|null The integration details
     */
    public function getIntegrationDetails()
    {
        return $this->getConfigData('integration_details') ?? null;
    }

    /**
     * Retrieves disable auto shipment creation flag
     * @return bool|false
     */
    public function getDisableAutoShipmentCreation()
    {
        return $this->getConfigData('disable_auto_shipment') ?? false;
    }

    public static function getRateType(string $deliveryDate): string
    {
        $todayString = date('Y-m-d');
        return $todayString === $deliveryDate ? 'same' : 'next';
    }

    /**
     * Parses the ISO 8601 date string into DateTime object.
     * @param $dateString string The ISO-8601 date string.
     * @return DateTime The parsed ISO-8601 date time value.
     */
    public static function parse8601(string $dateString): DateTime
    {
        $result = DateTime::createFromFormat(
            'Y-m-d\TH:i:s.v\Z',
            $dateString
        );

        $result->setTimezone(new DateTimeZone('Europe/Amsterdam'));

        return $result;
    }

    /**
     * Parses the ISO 8601 date only string into DateTime object.
     * @param $dateString string The ISO-8601 date string.
     * @return DateTime The parsed ISO-8601 date time value.
     */
    public static function parse8601Date(string $dateString): DateTime
    {
        $result = DateTime::createFromFormat(
            'Y-m-d',
            $dateString
        );

        $result->setTimezone(new DateTimeZone('Europe/Amsterdam'));

        return $result;
    }

    /**
     * @param $order
     * @param $shipment
     * @return void
     * @throws LocalizedException
     */
    public function sendTrunkrsShipment($order, $shipment)
    {
        // The shipment may already be registered with Trunkrs in this request, e.g. by
        // TrunkrsShipmentSaveAfter when automatic shipment creation is disabled. Registering
        // it again would create a second Trunkrs shipment (double label and cost).
        if ($this->hasTrunkrsTrack($shipment)) {
            return;
        }

        try {
            // post shipment to Shipping portal
            $addressData  = $order->getShippingAddress();

            $singleShipmentBody = [
                'reference' => $order->getIncrementId(),
                'recipient' => [
                    'name' =>  $order->getCustomerName(),
                    'email' => $addressData->getEmail(),
                    'phoneNumber' => $addressData->getTelephone(),
                    'location' => [
                        'address' => implode(' ', $addressData->getStreet()),
                        'postalCode' => $addressData->getPostcode(),
                        'city' => $addressData->getCity(),
                        'country' => $addressData->getCountryId()
                    ]
                ]
            ];

            $intendedDeliveryDate = $order->getTrunkrsDeliveryDate();
            if(!empty($intendedDeliveryDate)) {
                $singleShipmentBody['intendedDeliveryDate'] = $intendedDeliveryDate;
            }

            [$trunkrsNumber, $labelUrl] = $this->announceShipment($singleShipmentBody, true);

            try {
                $this->setTrack($shipment, $trunkrsNumber, $labelUrl);
                $shipment->save();
            } catch (\Throwable $e) {
                // Registered at Trunkrs, but the shipment will roll back in Magento: cancel it
                // at Trunkrs so a retry does not create a second Trunkrs shipment.
                $this->cancelTrunkrsShipment($trunkrsNumber);
                throw $e;
            }
        } catch (\Throwable $e) {
            $this->logger->critical($e->getMessage());
            throw new LocalizedException(
                __($e->getMessage())
            );
        }
    }

    /**
     * Registers one shipment with Trunkrs and returns [trunkrsNumber, labelUrl].
     *
     * Trunkrs rejects a shipment whose intendedDeliveryDate has no open timeslot any more
     * (NoTimeslotFound: date in the past, after the announce cut-off, or slot full). With
     * $retryWithoutDate the shipment is then registered once more without a date, so
     * Trunkrs picks the first available slot instead of the order becoming unshippable.
     * Other rejections (e.g. BadAddressError) are not retried.
     *
     * @param array $shipmentBody
     * @param bool $retryWithoutDate
     * @return string[]
     * @throws LocalizedException
     */
    public function announceShipment(array $shipmentBody, bool $retryWithoutDate = false): array
    {
        $body = $this->postShipment($shipmentBody);

        if ($retryWithoutDate && !empty($shipmentBody['intendedDeliveryDate']) && $this->isNoTimeslot($body)) {
            $this->logger->warning(sprintf(
                'Trunkrs has no timeslot for shipment %s on %s, registering it for the first available slot.',
                $shipmentBody['reference'] ?? '',
                $shipmentBody['intendedDeliveryDate']
            ));
            unset($shipmentBody['intendedDeliveryDate']);
            $body = $this->postShipment($shipmentBody);
        }

        return $this->parseCreatedShipment($body);
    }

    /**
     * @param array $shipmentBody
     * @return string
     */
    private function postShipment(array $shipmentBody): string
    {
        $client = new \GuzzleHttp\Client();
        $response = $client->post($this->getCreateShipmentEndpoint(), [
            'headers' => [
                'Authorization' => sprintf('Bearer %s', $this->getAccessToken()),
                'Content-Type' => 'application/json; charset=utf-8'],
            'json' => ['shipments' => [$shipmentBody]],
            'connect_timeout' => 10,
            'timeout' => 30,
        ]);

        return (string)$response->getBody();
    }

    /**
     * Whether Trunkrs rejected the shipment (nothing created) because there is no timeslot.
     *
     * @param string $body
     * @return bool
     */
    private function isNoTimeslot(string $body): bool
    {
        $data = json_decode($body);
        if (!is_object($data) || !empty($data->success) || empty($data->failed)) {
            return false;
        }

        return in_array('NoTimeslotFound', explode(', ', $this->getRejectionReason($data)), true);
    }

    /**
     * Best-effort cancellation of a Trunkrs shipment (same endpoint as TrunkrsCancelShipment).
     *
     * @param string $trunkrsNumber
     * @return void
     */
    public function cancelTrunkrsShipment(string $trunkrsNumber): void
    {
        if (isset($this->cancelledShipments[$trunkrsNumber])) {
            return;
        }
        $this->cancelledShipments[$trunkrsNumber] = true;

        try {
            $client = new \GuzzleHttp\Client();
            $client->delete($this->getCancelShipmentEndpoint() . '/' . rawurlencode($trunkrsNumber), [
                'headers' => ['Authorization' => sprintf('Bearer %s', $this->getAccessToken())],
                'connect_timeout' => 10,
                'timeout' => 30,
            ]);
        } catch (\Throwable $e) {
            $this->logger->critical(sprintf(
                'Could not cancel Trunkrs shipment %s after a failed save: %s',
                $trunkrsNumber,
                $e->getMessage()
            ));
        }
    }

    /**
     * Validates the Trunkrs "create shipment" response and returns [trunkrsNumber, labelUrl].
     *
     * @param string $body
     * @return string[]
     * @throws LocalizedException
     */
    public function parseCreatedShipment(string $body): array
    {
        $data = json_decode($body);
        $created = (is_object($data) && isset($data->success) && is_array($data->success))
            ? ($data->success[0] ?? null)
            : null;

        $trunkrsNumber = is_object($created) ? ($created->trunkrsNumber ?? null) : null;
        if (is_int($trunkrsNumber)) {
            $trunkrsNumber = (string)$trunkrsNumber;
        }
        $labelUrl = is_object($created) ? ($created->labelUrl ?? null) : null;

        if (!is_string($trunkrsNumber) || !preg_match('/^[A-Za-z0-9-]{1,64}$/', $trunkrsNumber)
            || !is_string($labelUrl) || $labelUrl === '') {
            $reason = $this->getRejectionReason($data);
            throw new LocalizedException($reason !== ''
                ? __('Trunkrs did not accept the shipment: %1', $reason)
                : __('Trunkrs did not return a valid shipment.'));
        }

        return [$trunkrsNumber, $labelUrl];
    }

    /**
     * Reads the rejection reason(s) Trunkrs gives in failedDesc, e.g. "BadAddressError".
     *
     * @param mixed $data
     * @return string
     */
    private function getRejectionReason($data): string
    {
        if (!is_object($data) || !isset($data->failedDesc) || !is_object($data->failedDesc)) {
            return '';
        }

        $reasons = [];
        foreach (get_object_vars($data->failedDesc) as $failure) {
            if (is_object($failure) && isset($failure->name) && is_string($failure->name)) {
                $reasons[] = $failure->name;
            }
        }

        return implode(', ', array_unique($reasons));
    }

    /**
     * Downloads a shipping label (http and https URLs only).
     *
     * @param string $labelUrl
     * @return string
     * @throws LocalizedException
     */
    public function downloadLabel(string $labelUrl): string
    {
        $scheme = strtolower((string)parse_url($labelUrl, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new LocalizedException(__('Trunkrs returned an invalid label URL.'));
        }

        $client = new \GuzzleHttp\Client();
        $response = $client->get($labelUrl, [
            'allow_redirects' => ['protocols' => ['http', 'https']],
            'connect_timeout' => 10,
            'timeout' => 60,
        ]);

        return (string)$response->getBody();
    }

    /**
     * Whether the shipment already carries a Trunkrs track number.
     *
     * @param \Magento\Sales\Model\Order\Shipment $shipment
     * @return bool
     */
    public function hasTrunkrsTrack($shipment): bool
    {
        foreach ($shipment->getAllTracks() as $track) {
            if ($track->getCarrierCode() === self::CARRIER_CODE && $track->getTrackNumber()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param $shipment
     * @param $trunkrsNumber
     * @param $labelUrl
     * @return void
     */
    private function setTrack($shipment, $trunkrsNumber, $labelUrl)
    {
        $track = $this->trackFactory->create();
        $track->setCarrierCode(self::CARRIER_CODE);
        $track->setTitle(Shipping::TRUNKRS);
        $track->setTrackNumber($trunkrsNumber);

        $shipment->addTrack($track)
            ->setShippingAddressId($trunkrsNumber)
            ->setShippingLabel($this->downloadLabel($labelUrl));
    }
}
