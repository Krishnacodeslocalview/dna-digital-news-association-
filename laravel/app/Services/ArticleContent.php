<?php
namespace App\Services;

class ArticleContent
{
    public const MARKDOWN = "\x1eDNA-MARKDOWN\n";
    public const TEXT = "\x1eDNA-TEXT\n";

    public static function unpack(string $content): array
    {
        if (str_starts_with($content, self::MARKDOWN)) return ['content' => substr($content, strlen(self::MARKDOWN)), 'contentFormat' => 'markdown'];
        return ['content' => str_starts_with($content, self::TEXT) ? substr($content, strlen(self::TEXT)) : $content, 'contentFormat' => 'text'];
    }

    public static function pack(string $content, string $format): string
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        if ($format === 'markdown') return self::MARKDOWN.$content;
        return str_starts_with($content, self::MARKDOWN) || str_starts_with($content, self::TEXT) ? self::TEXT.$content : $content;
    }

    public static function plain(string $stored): string
    {
        $data = self::unpack($stored);
        if ($data['contentFormat'] === 'text') return $data['content'];
        return preg_replace('/\*\*([^*\n]+)\*\*|\*([^*\n]+)\*/u', '$1$2', preg_replace('/^#{1,3} /m', '', $data['content']));
    }
}

