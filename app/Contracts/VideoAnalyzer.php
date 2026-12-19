<?php

namespace App\Contracts;

interface VideoAnalyzer
{
    /**
     * @return array<string, mixed>
     */
    public function analyze(string $url): array;
}
