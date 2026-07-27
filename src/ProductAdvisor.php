<?php

final class ProductAdvisor
{
    private string $model;
    private string $ollamaEndpoint;
    private float $temperature;

    public function __construct(
        string $model = 'qwen2.5:7b',
        string $ollamaEndpoint = 'http://127.0.0.1:11434/api/generate',
        float $temperature = 0.3
    ) {
        $this->model = $model;
        $this->ollamaEndpoint = $ollamaEndpoint;
        $this->temperature = $temperature;
    }

    public function compareProducts(string $id1, string $id2, string $userQuery): string
    {
        set_time_limit(1200);

        $productA = $this->fetchProduct($id1);
        $productB = $this->fetchProduct($id2);

        $prompt = $this->buildPrompt($productA, $productB, $userQuery);

        return $this->generateResponse($prompt);
    }

    public function fetchProduct(string $idOrUrl): array
    {
        $candidates = [];
        if ($this->isUrl($idOrUrl)) {
            $candidates[] = $idOrUrl;
        } else {
            $candidates = [
                sprintf('https://electromoises.pt/%s', rawurlencode($idOrUrl)),
                sprintf('https://electromoises.pt/products/%s', rawurlencode($idOrUrl)),
                sprintf('https://electromoises.pt/product/%s', rawurlencode($idOrUrl)),
                sprintf('https://electromoises.pt/produto/%s', rawurlencode($idOrUrl)),
                sprintf('https://electromoises.pt/?s=%s', rawurlencode($idOrUrl)),
            ];
        }
  
        foreach ($candidates as $url) {
            $html = $this->httpGet($url);
            if ($html === null) {
                continue;
            }

            $parsed = $this->parseProductPage($html, $idOrUrl, $url);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        if (!$this->isUrl($idOrUrl)) {
            $search = $this->searchProducts($idOrUrl, 1);
            if (!empty($search['product_urls'])) {
                return $this->fetchProduct($search['product_urls'][0]);
            }
        }

        throw new InvalidArgumentException(sprintf('Product with id "%s" was not found on electromoises.pt.', $idOrUrl));
    }

    public function searchProducts(string $query, int $limit = 2): array
    {
        $searchUrl = sprintf('https://electromoises.pt/?s=%s', rawurlencode($query));
        $html = $this->httpGet($searchUrl);
        if ($html === null) {
            return ['search_url' => $searchUrl, 'product_urls' => []];
        }

        $productUrls = $this->parseSearchResults($html, $query, $limit);

        return ['search_url' => $searchUrl, 'product_urls' => $productUrls];
    }

    private function parseSearchResults(string $html, string $query, int $limit = 2): array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        if (!@$dom->loadHTML($html)) {
            libxml_clear_errors();
            return [];
        }

        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//a[@href]');
        $productUrls = [];

        foreach ($links as $link) {
            $href = trim($link->getAttribute('href'));
            if ($href === '') {
                continue;
            }

            $normalized = $this->normalizeUrl($href);
            if ($normalized === null) {
                continue;
            }

            $path = parse_url($normalized, PHP_URL_PATH) ?: '';

            // Accept multiple possible product URL prefixes used by the site
            $validPrefixes = ['/products/', '/product/', '/produto/'];
            $matchedPrefix = false;
            foreach ($validPrefixes as $pref) {
                if (stripos($path, $pref) === 0) {
                    $matchedPrefix = true;
                    break;
                }
            }

            if (!$matchedPrefix) {
                continue;
            }

            if (in_array($normalized, ['https://electromoises.pt/products', 'https://electromoises.pt/products/'], true)) {
                continue;
            }

            if (!in_array($normalized, $productUrls, true)) {
                $productUrls[] = $normalized;
            }
        }

        $productUrls = $this->prioritizeSearchResults($productUrls, $query);

        return array_slice($productUrls, 0, $limit);
    }

    private function prioritizeSearchResults(array $productUrls, string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return $productUrls;
        }

        $normalizedQuery = strtolower(preg_replace('/[^a-z0-9]+/', '-', $query));
        $codeTokens = array_filter(array_map('trim', preg_split('/[^a-z0-9]+/', strtolower($query))), function (string $token): bool {
            return strlen($token) >= 3 && preg_match('/\d/', $token);
        });

        $matched = [];
        $others = [];
        foreach ($productUrls as $url) {
            $urlLower = strtolower($url);
            if ($normalizedQuery !== '' && strpos($urlLower, $normalizedQuery) !== false) {
                $matched[] = $url;
                continue;
            }

            foreach ($codeTokens as $token) {
                if ($token !== '' && strpos($urlLower, $token) !== false) {
                    $matched[] = $url;
                    continue 2;
                }
            }

            $others[] = $url;
        }

        return array_values(array_merge($matched, array_diff($productUrls, $matched)));
    }

    private function normalizeUrl(string $href): ?string
    {
        $href = trim($href);
        if (stripos($href, 'http://') === 0 || stripos($href, 'https://') === 0) {
            return preg_replace('#^http://#i', 'https://', $href);
        }

        if (strpos($href, '/') === 0) {
            return 'https://electromoises.pt' . $href;
        }

        return null;
    }

    private function isUrl(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    private function httpGet(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                $options = [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 5,
                    CURLOPT_USERAGENT => 'ElectroMoisés-Agent/1.0',
                    CURLOPT_TIMEOUT => 15,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => 0,
                ];

                curl_setopt_array($ch, $options);
                $body = curl_exec($ch);
                $errno = curl_errno($ch);
                curl_close($ch);

                if ($body !== false && $errno === 0) {
                    return $body;
                }
            }
        }

        if (ini_get('allow_url_fopen')) {
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "User-Agent: ElectroMoisés-Agent/1.0\r\n",
                    'timeout' => 15,
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ],
            ]);

            $body = @file_get_contents($url, false, $context);
            if ($body !== false) {
                return $body;
            }
        }

        return $this->httpGetViaCommand($url);
    }

    private function httpGetViaCommand(string $url): ?string
    {
        $command = [
            'curl',
            '-L',
            '--max-redirs',
            '5',
            '--connect-timeout',
            '5',
            '--max-time',
            '15',
            '-A',
            'ElectroMoisés-Agent/1.0',
            '--insecure',
            '--url',
            $url,
        ];

        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            return null;
        }

        $body = stream_get_contents($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        if ($exitCode !== 0 || $body === false) {
            return null;
        }

        return $body;
    }

    private function parseProductPage(string $html, string $id, string $url): ?array
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        if (!@$dom->loadHTML($html)) {
            libxml_clear_errors();
            return null;
        }

        $xpath = new DOMXPath($dom);

        // Try common meta/title selectors
        $title = null;
        $metaTitle = $xpath->query('//meta[@property="og:title"]/@content');
        if ($metaTitle->length > 0) {
            $title = trim((string) $metaTitle->item(0)->nodeValue);
        }

        if ($title === null) {
            $h1 = $xpath->query('//h1');
            if ($h1->length > 0) {
                $title = trim($h1->item(0)->textContent);
            }
        }

        // Price: look for elements containing price-like classes or currency symbols
        $priceText = null;
        $priceNodes = $xpath->query('//*[contains(@class, "price") or contains(@class, "preco") or contains(@class, "woocommerce-Price-amount")]');
        foreach ($priceNodes as $node) {
            $text = trim($node->textContent);
            if (preg_match('/\d[\d\.,]*\s*(€|EUR)/iu', $text) || preg_match('/\d[\d\.,]*/', $text)) {
                $priceText = $text;
                break;
            }
        }

        // Fallback: search body for euro amounts
        if ($priceText === null) {
            if (preg_match('/(\d+[\d\.,]*)\s*(€|EUR)/iu', $html, $m)) {
                $priceText = $m[0];
            }
        }

        // Category: try breadcrumb or meta
        $category = '';
        $catNode = $xpath->query('//*[@class="posted_in" or contains(@class, "breadcrumb") or contains(@class, "category")]');
        if ($catNode->length > 0) {
            $category = trim($catNode->item(0)->textContent);
        }

        // Specifications: try common selectors that contain specs, product tabs or attributes
        $specs = '';
        $parts = [];

        $specNodes = $xpath->query('//*[contains(@class, "spec") or contains(@class, "especifica") or contains(@class, "product-attributes") or contains(@class, "woocommerce-product-attributes") or contains(@class, "description") or contains(@class, "short-description") or contains(@class, "product-description") or contains(@class, "product-tab-content") or contains(@id, "description") or contains(@id, "technical")]');
        if ($specNodes->length > 0) {
            foreach ($specNodes as $n) {
                $text = trim(preg_replace('/\s+/', ' ', $n->textContent));
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
        }

        // Fallback: capture the tab content directly from the raw HTML when the DOM selectors miss it
        preg_match_all('/<div\b[^>]*id="(tab-description|tab-technical)"[^>]*>(.*?)<\/div>/is', $html, $tabMatches, PREG_SET_ORDER);
        foreach ($tabMatches as $match) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags($match[2])));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        preg_match_all('/<div\b[^>]*class="[^"]*product-tab-content[^"]*"[^>]*>(.*?)<\/div>/is', $html, $tabMatches, PREG_SET_ORDER);
        foreach ($tabMatches as $match) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags($match[1])));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        if (!empty($parts)) {
            $specs = implode(' ; ', array_values(array_unique($parts)));
        }

        // If title and price found, return structured data
        if ($title !== null && $priceText !== null) {
            $price = $this->extractPrice((string) $priceText);

            return [
                'id' => $id,
                'name' => $this->sanitizeForPrompt($title),
                'category' => $this->sanitizeForPrompt($category ?: 'Produto'),
                'price' => $price,
                'specifications' => $this->sanitizeForPrompt($specs ?: ''),                'source_url' => $url,            ];
        }

        return null;
    }

    private function extractPrice(string $text): float
    {
        // Normalize comma and dot usage
        $text = str_replace(['€', 'EUR', '\xc2\xa0', '\u00a0'], ' ', $text);
        // Find the first number-like substring
        if (preg_match('/(\d+[\d\.,]*)/u', $text, $m)) {
            $num = $m[1];
            // If contains both dot and comma, assume dot thousands, comma decimals (European)
            if (strpos($num, ',') !== false && strpos($num, '.') !== false) {
                $num = str_replace('.', '', $num);
                $num = str_replace(',', '.', $num);
            } elseif (strpos($num, ',') !== false && strpos($num, '.') === false) {
                // Likely comma decimal
                $num = str_replace(',', '.', $num);
            }
            return (float) $num;
        }

        return 0.0;
    }

    private function buildPrompt(array $productA, array $productB, string $userQuery): string
    {
        $userQuery = $this->sanitizeForPrompt($userQuery);
        $productAName = $this->sanitizeForPrompt((string) $productA['name']);
        $productBName = $this->sanitizeForPrompt((string) $productB['name']);
        $productASpecs = $this->sanitizeForPrompt((string) $productA['specifications']);
        $productBSpecs = $this->sanitizeForPrompt((string) $productB['specifications']);
        $productAPrice = number_format((float) $productA['price'], 2, ',', '.');
        $productBPrice = number_format((float) $productB['price'], 2, ',', '.');

        return sprintf(
            "<|im_start|>system\nVocê é um assistente de compras objetivo para a Electro Moisés. Responda em Português de Portugal (PT-PT). Use apenas informação proveniente de electromoises.pt. Não adicione dados de outras fontes ou conhecimento geral. Use apenas as especificações fornecidas acima e não invente características que não estejam explícitas nos dados do site. Compare os dois produtos de forma objetiva e clara, e apresente uma tabela Markdown limpa com o preço e os 4 principais atributos técnicos. Declare explicitamente qual produto oferece o melhor value for money, com uma justificativa curta e objetiva.\n<|im_end|>\n<|im_start|>context\nConsulta do utilizador: %s\nProduto A\n- ID: %s\n- Nome: %s\n- Categoria: %s\n- Preço: %s EUR\n- Especificações: %s\nProduto B\n- ID: %s\n- Nome: %s\n- Categoria: %s\n- Preço: %s EUR\n- Especificações: %s\n<|im_end|>\n<|im_start|>user\nCompara estes dois produtos e responde à consulta do utilizador. Usa uma tabela Markdown curta e bem estruturada. Inclui o preço e os 4 melhores atributos técnicos. No fim, afirma claramente qual produto tem o melhor value for money.\n<|im_end|>\n<|im_start|>assistant",
            $userQuery,
            $this->sanitizeForPrompt((string) $productA['id']),
            $productAName,
            $this->sanitizeForPrompt((string) $productA['category']),
            $productAPrice,
            $productASpecs,
            $this->sanitizeForPrompt((string) $productB['id']),
            $productBName,
            $this->sanitizeForPrompt((string) $productB['category']),
            $productBPrice,
            $productBSpecs
        );
    }

    private function generateResponse(string $prompt): string
    {
        $payload = [
            'model' => $this->model,
            'prompt' => $prompt,
            'stream' => false,
            'temperature' => $this->temperature,
        ];
        // Prefer cURL when available
        if (function_exists('curl_init')) {
            $ch = curl_init($this->ollamaEndpoint);
            if ($ch === false) {
                throw new RuntimeException('Unable to initialize cURL.');
            }

            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT_MS => 600000,
                CURLOPT_CONNECTTIMEOUT_MS => 60000,
            ];

            curl_setopt_array($ch, $options);

            $response = curl_exec($ch);
            $errno = curl_errno($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);

            if ($response === false || $errno !== 0) {
                throw new RuntimeException(sprintf('cURL request failed: %s', $error ?: 'Unknown cURL error'));
            }

            if ($httpCode >= 400) {
                throw new RuntimeException(sprintf('Ollama returned HTTP %d.', $httpCode));
            }

            $decoded = json_decode($response, true);
        } else {
            // Fallback to file_get_contents POST
            if (!ini_get('allow_url_fopen')) {
                throw new RuntimeException('cURL not available and allow_url_fopen is disabled.');
            }

            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nUser-Agent: Electromoises-Agent/1.0\r\n",
                    'content' => $json,
                    'timeout' => 600,
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ],
            ]);

            $response = @file_get_contents($this->ollamaEndpoint, false, $context);
            if ($response === false) {
                throw new RuntimeException('file_get_contents POST to Ollama failed.');
            }

            $decoded = json_decode($response, true);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Ollama returned an invalid JSON response.');
        }

        if (!empty($decoded['error'])) {
            throw new RuntimeException((string) $decoded['error']);
        }

        return trim((string) ($decoded['response'] ?? ''));
    }

    private function sanitizeForPrompt(string $value): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $value));
    }
}
