<?php
/**
 * kkiapay - PrestaShop payment module
 *
 * Server-side client for the kkiapay transaction status API.
 *
 * @author    kkiapay <support.dev@kkiapay.me>
 * @copyright kkiapay
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class KkiapayApiClient
{
    const BASE_URL = 'https://api.kkiapay.me';
    const SANDBOX_URL = 'https://api-sandbox.kkiapay.me';

    const STATUS_SUCCESS = 'SUCCESS';
    const STATUS_PENDING = 'PENDING';

    /** Decision codes returned by checkTransaction(). */
    const RESULT_OK = 'ok';
    const RESULT_INVALID_ID = 'invalid_id';
    const RESULT_UNREACHABLE = 'unreachable';
    const RESULT_PENDING = 'pending';
    const RESULT_NOT_SUCCESS = 'not_success';
    const RESULT_AMOUNT_MISMATCH = 'amount_mismatch';
    const RESULT_STATE_MISMATCH = 'state_mismatch';

    private $publicKey;
    private $privateKey;
    private $secret;
    private $sandbox;

    /** @var callable|null test hook: function (string $url, array $headers, string $body): ?string */
    private $transport;

    public function __construct($publicKey, $privateKey, $secret, $sandbox = false, $transport = null)
    {
        $this->publicKey = (string) $publicKey;
        $this->privateKey = (string) $privateKey;
        $this->secret = (string) $secret;
        $this->sandbox = (bool) $sandbox;
        $this->transport = $transport;
    }

    /**
     * kkiapay transaction ids are short alphanumeric strings.
     */
    public static function isValidTransactionId($transactionId)
    {
        return is_string($transactionId) && (bool) preg_match('/^[A-Za-z0-9_-]{1,64}$/', $transactionId);
    }

    /**
     * Calls POST /api/v1/transactions/status.
     *
     * @return array|null decoded response, or null when the API could not be reached / answered garbage
     */
    public function getTransactionStatus($transactionId)
    {
        $url = ($this->sandbox ? self::SANDBOX_URL : self::BASE_URL) . '/api/v1/transactions/status';
        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'X-API-KEY: ' . $this->publicKey,
            'X-PRIVATE-KEY: ' . $this->privateKey,
            'X-SECRET-KEY: ' . $this->secret,
        ];
        $body = json_encode(['transactionId' => $transactionId]);

        $raw = $this->transport ? call_user_func($this->transport, $url, $headers, $body) : $this->post($url, $headers, $body);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Verifies a transaction against what the shop expects.
     *
     * @param string $transactionId id sent back by the widget (untrusted)
     * @param int $expectedAmount amount the customer must have paid, in XOF
     * @param int $cartId cart the payment must belong to
     *
     * @return array{0: string, 1: array|null} [decision, api response]
     */
    public function checkTransaction($transactionId, $expectedAmount, $cartId)
    {
        if (!self::isValidTransactionId($transactionId)) {
            return [self::RESULT_INVALID_ID, null];
        }

        $response = $this->getTransactionStatus($transactionId);
        if ($response === null || !isset($response['status'])) {
            return [self::RESULT_UNREACHABLE, $response];
        }
        if ($response['status'] === self::STATUS_PENDING) {
            return [self::RESULT_PENDING, $response];
        }
        if ($response['status'] !== self::STATUS_SUCCESS) {
            return [self::RESULT_NOT_SUCCESS, $response];
        }
        // The API must confirm the very transaction we asked about.
        if (isset($response['transactionId']) && (string) $response['transactionId'] !== $transactionId) {
            return [self::RESULT_NOT_SUCCESS, $response];
        }
        if (!isset($response['amount']) || !is_numeric($response['amount'])
            || (int) round((float) $response['amount']) < (int) $expectedAmount) {
            return [self::RESULT_AMOUNT_MISMATCH, $response];
        }

        $state = self::decodeState(isset($response['state']) ? $response['state'] : null);
        if (isset($state['cart_id']) && (int) $state['cart_id'] !== (int) $cartId) {
            return [self::RESULT_STATE_MISMATCH, $response];
        }

        return [self::RESULT_OK, $response];
    }

    /**
     * The widget "data" comes back as "state" — either an object or a JSON string.
     */
    public static function decodeState($state)
    {
        if (is_string($state)) {
            $state = json_decode($state, true);
        }

        return is_array($state) ? $state : [];
    }

    private function post($url, array $headers, $body)
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $result = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($result === false || $code < 200 || $code >= 300) {
            return null;
        }

        return $result;
    }
}
