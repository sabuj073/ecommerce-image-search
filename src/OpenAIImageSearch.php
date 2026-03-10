<?php

namespace Sabuj073\EcommerceImageSearch;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class OpenAIImageSearch
{
    protected array $config;
    protected string $baseUrl = 'https://api.openai.com/v1';

    protected array $rootConfig = [];

    public function __construct(array $config)
    {
        $this->rootConfig = $config;
        $this->config = $config['openai'] ?? $config;
    }

    protected function client(): PendingRequest
    {
        $key = $this->config['api_key'] ?? '';
        if (empty($key)) {
            throw new \RuntimeException('OPENAI_API_KEY is not set.');
        }
        return Http::withToken($key)
            ->timeout(60)
            ->baseUrl($this->baseUrl);
    }

    /**
     * Describe image using OpenAI Vision. Returns text suitable for search.
     */
    public function describeImage(string $imagePathOrUrl): string
    {
        $isUrl = str_starts_with($imagePathOrUrl, 'http://') || str_starts_with($imagePathOrUrl, 'https://');
        $imageContent = $isUrl
            ? ['type' => 'image_url', 'image_url' => ['url' => $imagePathOrUrl]]
            : ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,' . base64_encode(file_get_contents($imagePathOrUrl))]];

        $response = $this->client()->post('/chat/completions', [
            'model' => $this->config['vision_model'] ?? 'gpt-4o-mini',
            'max_tokens' => $this->rootConfig['max_tokens_vision'] ?? 300,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Describe this product or image in a short, detailed way for ecommerce search. Include object type, colors, style, key features, and text if visible. One paragraph only.',
                        ],
                        $imageContent,
                    ],
                ],
            ],
        ]);

        $data = $response->json();
        if (!$response->successful() || empty($data['choices'][0]['message']['content'])) {
            throw new \RuntimeException('OpenAI Vision failed: ' . ($data['error']['message'] ?? $response->body()));
        }
        return trim($data['choices'][0]['message']['content']);
    }

    /**
     * Get embedding vector for text (for product title/description or image description).
     */
    public function embedText(string $text): array
    {
        $response = $this->client()->post('/embeddings', [
            'model' => $this->config['embedding_model'] ?? 'text-embedding-3-small',
            'input' => $text,
        ]);

        $data = $response->json();
        if (!$response->successful() || empty($data['data'][0]['embedding'])) {
            throw new \RuntimeException('OpenAI Embeddings failed: ' . ($data['error']['message'] ?? $response->body()));
        }
        return $data['data'][0]['embedding'];
    }

    /**
     * Get search vector for an image: describe with Vision then embed. Use this to search products.
     */
    public function embedImageForSearch(string $imagePathOrUrl): array
    {
        $description = $this->describeImage($imagePathOrUrl);
        return $this->embedText($description);
    }

    /**
     * Cosine similarity between two vectors (0 to 1). Higher = more similar.
     */
    public static function cosineSimilarity(array $a, array $b): float
    {
        $n = count($a);
        if ($n !== count($b) || $n === 0) {
            return 0.0;
        }
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }
        $denom = sqrt($normA) * sqrt($normB);
        return $denom > 0 ? $dot / $denom : 0.0;
    }

    /**
     * Search products by image. Each product must have 'embedding' key (array of floats).
     * Returns items sorted by similarity (highest first).
     *
     * @param string $imagePathOrUrl
     * @param array $products Array of arrays/objects with at least 'embedding' key
     * @param int $limit
     * @return array
     */
    public function searchByImage(string $imagePathOrUrl, array $products, int $limit = 10): array
    {
        $queryEmbedding = $this->embedImageForSearch($imagePathOrUrl);
        return $this->searchByEmbedding($queryEmbedding, $products, $limit);
    }

    /**
     * Search products by embedding vector.
     */
    public function searchByEmbedding(array $queryEmbedding, array $products, int $limit = 10): array
    {
        $scored = [];
        foreach ($products as $index => $product) {
            $embedding = $product['embedding'] ?? ($product->embedding ?? null);
            if (!is_array($embedding)) {
                continue;
            }
            $score = static::cosineSimilarity($queryEmbedding, $embedding);
            $scored[] = ['product' => $product, 'score' => $score, 'index' => $index];
        }
        usort($scored, fn ($x, $y) => $y['score'] <=> $x['score']);
        return array_slice($scored, 0, $limit);
    }
}
