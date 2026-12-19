<?php

namespace App\Services;

use Illuminate\Support\Str;

class BlogSeoAnalyzer
{
    /** @param array<string, mixed> $data */
    public function analyze(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        $slug = trim((string) ($data['slug'] ?? ''));
        $body = (string) ($data['body'] ?? '');
        $excerpt = trim((string) ($data['excerpt'] ?? ''));
        $keyword = Str::lower(trim((string) ($data['focus_keyword'] ?? '')));
        $plainBody = trim(strip_tags($body));
        $checks = [];

        $checks[] = $this->check('Focus keyword in title', $keyword !== '' && Str::contains(Str::lower($title), $keyword), 'Add the focus keyword naturally to the title.');
        $checks[] = $this->check('Focus keyword in meta title', $keyword !== '' && Str::contains(Str::lower((string) ($data['meta_title'] ?? '')), $keyword), 'Use the focus keyword in the meta title.');
        $metaDescriptionLength = strlen((string) ($data['meta_description'] ?? ''));
        $checks[] = $this->check('Meta description length', $metaDescriptionLength >= 120 && $metaDescriptionLength <= 165, 'Write a useful meta description between 120 and 165 characters.');
        $checks[] = $this->check('Readable URL', $slug !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1, 'Use lowercase words separated by hyphens.');
        $checks[] = $this->check('Article content completeness', str_word_count($plainBody) >= 300, 'Add at least 300 words of useful content.');
        $checks[] = $this->check('Heading structure', preg_match('/<h[2-6]\b/i', $body) === 1, 'Add descriptive H2 or H3 headings.');
        $checks[] = $this->check('Internal links', preg_match('/href=["\'][^"\']*(?:\/blog|'.preg_quote((string) config('app.url'), '/').')[^"\']*["\']/i', $body) === 1, 'Add at least one relevant internal link.');
        $checks[] = $this->check('Featured image', filled($data['featured_image'] ?? null), 'Add a featured image for sharing and discovery.');
        $checks[] = $this->check('Image alt attributes', ! preg_match('/<img\b(?![^>]*\balt\s*=)/i', $body), 'Add alt text to every article image.');
        $checks[] = $this->check('Excerpt added', $excerpt !== '', 'Add an excerpt for archive pages and social previews.');
        $checks[] = $this->check('Canonical URL', blank($data['canonical_url'] ?? null) || filter_var($data['canonical_url'], FILTER_VALIDATE_URL) !== false, 'Use a valid absolute canonical URL.');

        $score = (int) round(100 * collect($checks)->where('state', 'passed')->count() / max(1, count($checks)));

        return ['score' => $score, 'checks' => $checks, 'label' => $score >= 80 ? 'Good optimization' : ($score >= 55 ? 'Needs improvement' : 'Needs attention')];
    }

    /** @return array{label: string, state: string, message: string} */
    private function check(string $label, bool $passed, string $message): array
    {
        return ['label' => $label, 'state' => $passed ? 'passed' : 'warning', 'message' => $passed ? 'Looks good.' : $message];
    }
}
