<?php

namespace SquidWeb\CentralAi;

/**
 * Parts for the `content` of a message in text(), when a message mixes text and images.
 * The gateway keeps their order:
 *
 *     CentralAi::text([['role' => 'user', 'content' => [
 *         Content::text('Photo 1:'),
 *         Content::image($url, 'low'),
 *         Content::text('Photo 2:'),
 *         Content::image($fileId),
 *     ]]], ['json_schema' => [...], 'tier' => 'fast', 'wait' => 20]);
 *
 * Plain arrays in the same shape work just as well.
 */
final class Content
{
    /** @return array{type: 'text', text: string} */
    public static function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text];
    }

    /**
     * An image: an https URL, or a file id from CentralAi::upload(). `detail` is low, high
     * or auto (the default); only OpenAI models use it.
     *
     * @return array<string, string>
     */
    public static function image(string $source, ?string $detail = null): array
    {
        $part = str_starts_with($source, 'https://')
            ? ['type' => 'image', 'url' => $source]
            : ['type' => 'image', 'file_id' => $source];

        return $detail !== null ? $part + ['detail' => $detail] : $part;
    }
}
