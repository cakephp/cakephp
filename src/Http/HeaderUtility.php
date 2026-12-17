<?php
declare(strict_types=1);

namespace Cake\Http;

use Cake\Utility\Text;

/**
 * Provides helper methods related to HTTP headers
 */
class HeaderUtility
{
    /**
     * Get an array representation of the HTTP Link header values.
     *
     * @param array $linkHeaders An array of Link header strings.
     * @return array
     */
    public static function parseLinks(array $linkHeaders): array
    {
        $result = [];
        foreach ($linkHeaders as $linkHeader) {
            $result[] = static::parseLinkItem($linkHeader);
        }

        return $result;
    }

    /**
     * Parses one item of the HTTP link header into an array
     *
     * @param string $value The HTTP Link header part
     * @return array<string, mixed>
     */
    protected static function parseLinkItem(string $value): array
    {
        preg_match('/<(.*)>[; ]?[; ]?(.*)?/i', $value, $matches);

        if ($matches === []) {
            return [];
        }

        $url = $matches[1];
        $parsedParams = ['link' => $url];

        $params = $matches[2] ?? null;
        if (!$params) {
            return $parsedParams;
        }

        $explodedParams = explode(';', $params);
        foreach ($explodedParams as $param) {
            $explodedParam = explode('=', $param);
            $trimmedKey = trim($explodedParam[0]);
            $trimmedValue = trim($explodedParam[1], '"');
            if ($trimmedKey === 'title*') {
                // See https://www.rfc-editor.org/rfc/rfc8187#section-3.2.3
                preg_match("/(.*)'(.*)'(.*)/i", $trimmedValue, $matches);
                assert(!empty($matches[1]) && !empty($matches[2]) && !empty($matches[3]));
                $trimmedValue = [
                    'language' => $matches[2],
                    'encoding' => $matches[1],
                    'value' => urldecode($matches[3]),
                ];
            }
            $parsedParams[$trimmedKey] = $trimmedValue;
        }

        return $parsedParams;
    }

    /**
     * Parse the Accept header value into weight => value mapping.
     *
     * @param string $header The header value to parse
     * @return array<string, array<string>>
     */
    public static function parseAccept(string $header): array
    {
        $accept = [];
        if (!$header) {
            return $accept;
        }

        $headers = explode(',', $header);
        foreach (array_filter($headers) as $value) {
            $prefValue = '1.0';
            $value = trim($value);

            $semiPos = strpos($value, ';');
            if ($semiPos !== false) {
                $params = explode(';', $value);
                $value = trim($params[0]);
                foreach ($params as $param) {
                    $qPos = strpos($param, 'q=');
                    if ($qPos !== false) {
                        $prefValue = substr($param, $qPos + 2);
                    }
                }
            }

            $accept[$prefValue] ??= [];
            if ($prefValue) {
                $accept[$prefValue][] = $value;
            }
        }
        krsort($accept);

        return $accept;
    }

    /**
     * @param string $value The WWW-Authenticate header
     * @return array
     */
    public static function parseWwwAuthenticate(string $value): array
    {
        preg_match_all(
            '@(\w+)=(?:(?:")([^"]+)"|([^\s,$]+))@',
            $value,
            $matches,
            PREG_SET_ORDER,
        );

        $return = [];
        foreach ($matches as $match) {
            /** @phpstan-ignore-next-line */
            $return[$match[1]] = $match[3] ?? $match[2];
        }

        return $return;
    }

    /**
     * Get the string for a header parameter, such as the `filename` of a `Content-Disposition` header.
     *
     * The value is sent as a quoted string transliterated to ASCII. If that changes the value and
     * a charset is given, the original value is added as an extended parameter (RFC 8187).
     *
     * @param string $name The name of the header parameter
     * @param string $value The value of the header parameter
     * @param string|null $charset The charset of the value, or null to send only the quoted string
     * @return string
     * @internal
     */
    public static function parameterToString(string $name, string $value, ?string $charset = null): string
    {
        $fallback = str_replace(['"', '\\', "\r", "\n"], '', $value);
        if (preg_match('//u', $fallback)) {
            $fallback = Text::transliterate($fallback);
        }
        // Replace what transliteration left that a quoted string can't hold
        $pattern = '/[^\x20-\x7e]/';
        $fallback = (string)(preg_replace($pattern . 'u', '_', $fallback) ?? preg_replace($pattern, '_', $fallback));

        $return = sprintf('%s="%s"', $name, $fallback);
        if ($charset !== null && $value !== $fallback) {
            $return .= sprintf("; %s*=%s''%s", $name, strtolower($charset), rawurlencode($value));
        }

        return $return;
    }
}
