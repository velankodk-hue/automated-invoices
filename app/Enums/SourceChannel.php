<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How a source delivers its records (sources.channel, import_batches.channel).
 */
enum SourceChannel: string
{
    use HasValues;

    case McpPush = 'mcp_push';
    case ApiPull = 'api_pull';
    case FileUpload = 'file_upload';
    case Webhook = 'webhook';

    public function label(): string
    {
        return match ($this) {
            self::McpPush => __('MCP push'),
            self::ApiPull => __('API pull'),
            self::FileUpload => __('File upload'),
            self::Webhook => __('Webhook'),
        };
    }
}
