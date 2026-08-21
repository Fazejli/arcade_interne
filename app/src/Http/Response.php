<?php

declare(strict_types=1);

namespace App\Http;

class Response
{
    /** @param array<string, mixed> $data */
    public function __construct(
        private readonly array $data,
        private readonly int $status = 200,
    ) {
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
