<?php

declare(strict_types=1);

namespace Pidgey\Http;

/**
 * Who sent a request, read from its `User-Agent` header (see
 * `api/endpoints/sending.md`). The header is controlled by the caller, so these values are
 * diagnostic information only and never drive behaviour.
 */
final readonly class ClientIdentity
{
    private const OTHER = 'other';

    private const UNKNOWN_VERSION = 'unknown';

    /** Product names and their client types, in precedence order. */
    private const PRODUCTS = [
        'pidgey-cli' => 'cli',
        'pidgey-client-node' => 'node',
        'pidgey-client-python' => 'python',
    ];

    private const VERSION_PATTERN = '/\A[0-9]+\.[0-9]+\.[0-9]+[A-Za-z0-9.+\-]*\z/';

    private const MAX_VERSION_LENGTH = 32;

    private const MAX_USER_AGENT_LENGTH = 200;

    /**
     * Builds the identity.
     *
     * @param string      $client        Client type: `cli`, `node`, `python` or `other`.
     * @param string      $clientVersion The version, or `unknown`.
     * @param string|null $userAgent     The header, sanitized and truncated; null when missing.
     */
    private function __construct(
        public string $client,
        public string $clientVersion,
        public ?string $userAgent,
    ) {
    }

    /**
     * Reads the identity from the raw header value.
     *
     * The first product name of the precedence list present in the header decides the type,
     * whatever its position; a repeated name counts the first time.
     *
     * @param string|null $header The `User-Agent` as received, or null when it was not sent.
     *
     * @return self
     */
    public static function fromHeader(?string $header): self
    {
        $userAgent = $header === null ? null : self::loggable($header);
        $versions = self::versions($header ?? '');

        foreach (self::PRODUCTS as $name => $client) {
            if (array_key_exists($name, $versions)) {
                return new self($client, self::validVersion($versions[$name]), $userAgent);
            }
        }

        return new self(self::OTHER, self::UNKNOWN_VERSION, $userAgent);
    }

    /**
     * Splits the header on spaces into products.
     *
     * @param string $header Raw header value.
     *
     * @return array<string, string> Version (empty for a bare name) keyed by product name.
     */
    private static function versions(string $header): array
    {
        $versions = [];

        foreach (explode(' ', $header) as $product) {
            [$name, $version] = array_pad(explode('/', $product, 2), 2, '');
            $versions[$name] ??= $version;
        }

        return $versions;
    }

    /**
     * Returns the version when it is valid, else `unknown`.
     *
     * @param string $version Version of a product.
     *
     * @return string
     */
    private static function validVersion(string $version): string
    {
        $valid = strlen($version) <= self::MAX_VERSION_LENGTH && preg_match(self::VERSION_PATTERN, $version) === 1;

        return $valid ? $version : self::UNKNOWN_VERSION;
    }

    /**
     * Replaces every byte outside printable ASCII with "?" and cuts the value.
     *
     * @param string $header Raw header value.
     *
     * @return string
     */
    private static function loggable(string $header): string
    {
        return substr((string) preg_replace('/[^\x20-\x7E]/', '?', $header), 0, self::MAX_USER_AGENT_LENGTH);
    }
}
