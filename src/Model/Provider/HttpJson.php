<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model\Provider;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * POSTs JSON and returns the decoded response, with readable errors (API keys never appear in them).
 */
class HttpJson
{
    /**
     * @var CurlFactory
     */
    private CurlFactory $curlFactory;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @param CurlFactory $curlFactory
     * @param Json $json
     */
    public function __construct(CurlFactory $curlFactory, Json $json)
    {
        $this->curlFactory = $curlFactory;
        $this->json = $json;
    }

    /**
     * POST a JSON body.
     *
     * @param string $url
     * @param array<string,mixed> $body
     * @param array<string,string> $headers
     * @param int $timeout
     * @param string $providerName For error messages
     * @return array<mixed>
     * @throws LocalizedException
     */
    public function post(string $url, array $body, array $headers, int $timeout, string $providerName): array
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout($timeout);
        $curl->setOptions([CURLOPT_CONNECTTIMEOUT => min(10, $timeout)]);
        $curl->setHeaders(['Content-Type' => 'application/json'] + $headers);
        try {
            $curl->post($url, (string) $this->json->serialize($body));
        } catch (\Exception $e) {
            throw new LocalizedException(__('%1 could not be reached: %2', $providerName, $e->getMessage()));
        }
        $status = $curl->getStatus();
        $raw = (string) $curl->getBody();
        try {
            $data = $raw !== '' ? $this->json->unserialize($raw) : null;
        } catch (\InvalidArgumentException $e) {
            $data = null;
        }
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            $message = is_array($data) ? $this->errorMessage($data) : mb_substr(strip_tags($raw), 0, 200);
            throw new LocalizedException(__('%1 returned HTTP %2: %3', $providerName, $status, $message));
        }
        return $data;
    }

    /**
     * Error text from a provider's JSON error body.
     *
     * @param array<mixed> $data
     * @return string
     */
    private function errorMessage(array $data): string
    {
        $error = $data['error'] ?? $data;
        if (is_array($error)) {
            return (string) ($error['message'] ?? json_encode($error));
        }
        return (string) $error;
    }
}
