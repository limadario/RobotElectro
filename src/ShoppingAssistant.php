<?php
require_once __DIR__ . '/ProductAdvisor.php';

class ShoppingAssistant
{
    private string $model;
    private string $ollamaUrl;
    private string $websiteUrl;

    public function __construct(string $model = 'qwen3:14b', string $ollamaUrl = 'http://127.0.0.1:11434', string $websiteUrl = 'https://electromoises.pt')
    {
        $this->model = $model;
        $this->ollamaUrl = rtrim($ollamaUrl, '/');
        $this->websiteUrl = rtrim($websiteUrl, '/');
    }

    public function buildPrompt(string $productOne, string $productTwo, string $budget, string $useCase, string $userQuestion = ''): string
    {
        $questionPart = $userQuestion !== '' ? "The user asked: {$userQuestion}\n" : '';

        return <<<PROMPT
You are an AI shopping assistant for a technology store.
Compare these two products and recommend the best option for the user.
Provide a detailed answer that includes product descriptions, main technical specifications, and a clear comparison of strengths and weaknesses.
Use the available product information to explain why one product is better for the user's use case.

{$questionPart}Product 1: {$productOne}
Product 2: {$productTwo}
Budget: {$budget}
Use case: {$useCase}

Return:
1. A short description of each product with key technical details
2. A comparison of the products by price, performance, and use case
3. Best option
4. Why it is better
5. Best type of buyer for it
6. One short warning or caveat
7. A final recommendation in one sentence
PROMPT;
    }

    public function chat(array $history, array $context = []): array
    {
        set_time_limit(1200);

        // If the user shared electromoises.pt product URLs, try to fetch product details
        $productIds = [];
        foreach (array_reverse($history) as $turn) {
            if (!is_array($turn) || !isset($turn['role']) || strtolower((string)$turn['role']) !== 'user') {
                continue;
            }

            $content = (string) $turn['content'];
            if (preg_match_all('/https?:\/\/((?:www\.)?electromoises\.pt)(\/[^\s\"\']*)/i', $content, $matches)) {
                foreach ($matches[2] as $path) {
                    $path = preg_replace('/\?.*$/', '', $path);
                    $path = trim($path, '/');
                    if ($path === '') {
                        continue;
                    }
                    $segments = explode('/', $path);
                    $slug = end($segments);
                    if ($slug !== '') {
                        $productIds[] = $slug;
                    }
                    if (count($productIds) >= 2) {
                        break 2;
                    }
                }
            }
        }

        $sources = [];
        $debug = [];
        if (!empty($productIds)) {
            try {
                $advisor = new ProductAdvisor();
                foreach ($productIds as $i => $id) {
                    try {
                        $p = $advisor->fetchProduct($id);
                        $summary = sprintf('%s | %s EUR | %s', $p['name'] ?? '', number_format((float)($p['price'] ?? 0), 2, ',', '.'), $p['specifications'] ?? '');
                        if ($i === 0) {
                            $context['product_one'] = $summary;
                        } else {
                            $context['product_two'] = $summary;
                        }
                        if (!empty($p['source_url'])) {
                            $sources[] = $p['source_url'];
                        }
                        $debug['fetched_products'][] = [$id, $p['source_url'] ?? null];
                    } catch (Throwable $e) {
                        // record fetch error
                        $debug['errors'][] = 'fetchProduct(' . $id . '): ' . $e->getMessage();
                    }
                }
            } catch (Throwable $e) {
                $debug['errors'][] = 'advisor_init: ' . $e->getMessage();
            }
        } else {
            // No direct URL provided. Try searching Electromoises with the most explicit product query from history.
            $searchQuery = $this->getBestProductSearchQuery($history);

            if ($searchQuery !== '') {
                try {
                    $advisor = new ProductAdvisor();
                    $search = $advisor->searchProducts($searchQuery, 2);
                    $debug['search_query'] = $searchQuery;
                    $debug['search_result'] = $search;
                    foreach ($search['product_urls'] as $i => $url) {
                        try {
                            $p = $advisor->fetchProduct($url);
                            $summary = sprintf('%s | %s EUR | %s', $p['name'] ?? '', number_format((float)($p['price'] ?? 0), 2, ',', '.'), $p['specifications'] ?? '');
                            if ($i === 0) {
                                $context['product_one'] = $summary;
                            } else {
                                $context['product_two'] = $summary;
                            }
                            if (!empty($p['source_url'])) {
                                $sources[] = $p['source_url'];
                            }
                            $debug['fetched_products'][] = [$url, $p['source_url'] ?? null];
                        } catch (Throwable $e) {
                            $debug['errors'][] = 'fetchProduct(' . $url . '): ' . $e->getMessage();
                        }
                    }
                } catch (Throwable $e) {
                    $debug['errors'][] = 'searchProducts: ' . $e->getMessage();
                }
            }
        }

        if ($this->shouldIncludeCompanyInfo($history)) {
            $context['company_info'] = $this->fetchCompanyInfo();
        }

        $extractedTextParts = [];
        if (!empty($context['product_one'])) {
            $extractedTextParts[] = $context['product_one'];
        }
        if (!empty($context['product_two'])) {
            $extractedTextParts[] = $context['product_two'];
        }
        if (!empty($context['company_info'])) {
            $extractedTextParts[] = $context['company_info'];
        }

        $extractedText = implode("\n\n", $extractedTextParts);

        $prompt = $this->buildChatPrompt($history, $context);
        $answer = $this->generate($prompt);

        return [
            'prompt' => $prompt,
            'answer' => $answer,
            'sources' => array_values(array_unique($sources)),
            'debug' => $debug,
            'extracted_text' => $extractedText,
        ];
    }

    public function getRecommendation(array $data): array
    {
        set_time_limit(600);

        $context = [];
        $question = trim($data['user_question'] ?? '');
        if ($this->shouldIncludeCompanyInfo([['role' => 'user', 'content' => $question]])) {
            $context['company_info'] = $this->fetchCompanyInfo();
        }

        $productOne = $data['product_one'] ?? '';
        $productTwo = $data['product_two'] ?? '';
        $budget = $data['budget'] ?? '';
        $useCase = $data['use_case'] ?? '';
        $userQuestion = $data['user_question'] ?? '';

        $prompt = $this->buildPrompt($productOne, $productTwo, $budget, $useCase, $userQuestion);
        $answer = $this->generate($prompt);

        return [
            'prompt' => $prompt,
            'answer' => $answer,
        ];
    }

    private function shouldIncludeCompanyInfo(array $history): bool
    {
        $keywords = [
            'empresa',
            'serviços',
            'servico',
            'contacto',
            'contato',
            'telefone',
            'email',
            'morada',
            'localização',
            'localizacao',
            'loja',
            'endereço',
            'endereco',
            'site',
            'support',
            'suporte',
        ];

        foreach ($history as $turn) {
            if (!is_array($turn) || !isset($turn['content'])) {
                continue;
            }

            $content = $this->toLowerCase((string) $turn['content']);

            foreach ($keywords as $keyword) {
                if ($this->containsText($content, $keyword)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function buildChatPrompt(array $history, array $context = []): string
    {
        $lines = [];
        $lines[] = 'You are Electro Moisés, a friendly and objective tech shopping assistant for an electronics store.';
        $lines[] = 'Reply in Portuguese (PT-PT). Keep answers practical and helpful.';
        $lines[] = 'Use only official information from electromoises.pt. Do not use any other websites, external sources, or general world knowledge.';
        $lines[] = 'If the user asks about products, provide a detailed comparison with descriptions, technical specifications, and price/value analysis based only on electromoises.pt.';
        $lines[] = 'Include key features, performance, battery, display, connectivity, and any relevant technical detail from the product information.';
        $lines[] = 'If the user asks about the company, its services, locations, or support, answer only from official electromoises.pt information.';
        $lines[] = 'If the requested information is not available from electromoises.pt, say that it is unavailable from the official site and avoid guessing.';
        $lines[] = 'Do not wait for company data unless the user explicitly asks for company, services, address, phone, or email details.';
        $lines[] = 'If the user has incomplete information, do not ask about the type of store. Instead, answer using only information about Electromoises from electromoises.pt.';

        if (!empty($context['company_info'])) {
            $lines[] = 'Company information from the official site electromoises.pt:';
            $lines[] = $this->sanitizeText($context['company_info']);
        }

        if (!empty($context['product_one']) || !empty($context['product_two'])) {
            $lines[] = 'Current product context:';
            if (!empty($context['product_one'])) {
                $lines[] = '- Product 1: ' . $this->sanitizeText($context['product_one']);
            }
            if (!empty($context['product_two'])) {
                $lines[] = '- Product 2: ' . $this->sanitizeText($context['product_two']);
            }
            if (!empty($context['budget'])) {
                $lines[] = '- Budget: ' . $this->sanitizeText($context['budget']);
            }
            $lines[] = 'Do not invent any product details. Base your answer only on the current product context and official electromoises.pt information.';
            $lines[] = 'If the requested specifications are not available from electromoises.pt, say that they are unavailable from the official product information and avoid guessing.';
        }

        $lines[] = 'Conversation:';

        foreach ($history as $turn) {
            if (!is_array($turn)) {
                continue;
            }

            $role = isset($turn['role']) ? strtolower((string) $turn['role']) : 'user';
            $content = isset($turn['content']) ? $this->sanitizeText((string) $turn['content']) : '';

            if ($content === '') {
                continue;
            }

            $lines[] = ucfirst($role) . ': ' . $content;
        }

        $lines[] = 'Assistant:';

        return implode("\n", $lines);
    }

    private function sanitizeText(string $value): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $value));
    }

    private function toLowerCase(string $value): string
    {
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }

        return strtolower($value);
    }

    private function containsText(string $haystack, string $needle): bool
    {
        if (function_exists('mb_strpos')) {
            return mb_strpos($haystack, $needle, 0, 'UTF-8') !== false;
        }

        return strpos($haystack, $needle) !== false;
    }

    private function stringLength(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }

        return strlen($value);
    }

    private function getBestProductSearchQuery(array $history): string
    {
        $userQueries = [];
        foreach ($history as $turn) {
            if (!is_array($turn) || !isset($turn['role']) || strtolower((string)$turn['role']) !== 'user') {
                continue;
            }

            $content = trim((string)$turn['content']);
            if ($content !== '') {
                $userQueries[] = $content;
            }
        }

        if (empty($userQueries)) {
            return '';
        }

        $currentQuery = end($userQueries);
        if ($this->isProductFocusedQuery($currentQuery)) {
            return $currentQuery;
        }

        for ($i = count($userQueries) - 1; $i >= 0; $i--) {
            if ($this->isProductFocusedQuery($userQueries[$i])) {
                return $userQueries[$i];
            }
        }

        if (strlen($currentQuery) < 20) {
            foreach (array_reverse($userQueries) as $query) {
                if (strlen($query) >= 20) {
                    return $query;
                }
            }
        }

        return $currentQuery;
    }

    private function isProductFocusedQuery(string $query): bool
    {
        $normalized = strtolower($query);

        // If user included an explicit hashtag or product-like marker
        if (strpos($query, '#') !== false) {
            return true;
        }

        // Common Portuguese keywords that often denote product/company queries
        if (preg_match('/\b(ar condicionado|lg|composto de|monosplit|split|ar-condicionado)\b/i', $normalized) && strlen($query) >= 8) {
            return true;
        }

        // Detect model codes or tokens combining letters and digits (e.g. EZ09CYS, E14, A12B)
        if (preg_match('/\b[A-Za-z]{1,}[\-\s]?\d{1,}[A-Za-z0-9\-]*\b/', $query)) {
            return true;
        }

        // Previously supported pattern (legacy codes)
        if (preg_match('/\b[a-z]{2}\d{2}[a-z]{3}\b/i', $query)) {
            return true;
        }

        return false;
    }

    private function fetchCompanyInfo(): string
    {
        $html = $this->httpGet($this->websiteUrl);
        if ($html === null) {
            return 'Nenhuma informação da empresa está disponível no momento.';
        }

        $info = $this->parseCompanyInfo($html);
        if ($info === '') {
            return 'Nenhuma informação da empresa está disponível no momento.';
        }

        return $info;
    }

    private function parseCompanyInfo(string $html): string
    {
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        if (!@$dom->loadHTML($html)) {
            libxml_clear_errors();
            return '';
        }

        $xpath = new DOMXPath($dom);
        $parts = [];

        $title = $xpath->query('//title');
        if ($title->length > 0) {
            $parts[] = trim($title->item(0)->textContent);
        }

        $description = $xpath->query('//meta[@name="description"]/@content');
        if ($description->length > 0) {
            $parts[] = trim($description->item(0)->nodeValue);
        }

        $serviceNodes = $xpath->query('//*[contains(@class, "service") or contains(@class, "servico") or contains(@class, "services") or contains(@class, "features") or contains(@class, "solutions") or contains(@class, "product") or contains(@class, "offer")]');
        foreach ($serviceNodes as $node) {
            $text = $this->sanitizeText($node->textContent);
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        $contactText = $this->extractContactSummary($dom, $xpath);
        if ($contactText !== '') {
            $parts[] = $contactText;
        }

        $cleaned = array_filter(array_unique($parts), function ($value) {
            return $value !== '' && $this->stringLength($value) > 10;
        });

        return implode(' \n', $cleaned);
    }

    private function extractContactSummary(DOMDocument $dom, DOMXPath $xpath): string
    {
        $contacts = [];

        $phoneNodes = $xpath->query('//a[starts-with(normalize-space(@href), "tel:")]');
        foreach ($phoneNodes as $node) {
            $phone = trim(preg_replace('/\D+/', '', $node->textContent));
            if ($phone !== '') {
                $contacts[] = 'Telefone: ' . $phone;
            }
        }

        $emailNodes = $xpath->query('//a[starts-with(normalize-space(@href), "mailto:")]');
        foreach ($emailNodes as $node) {
            $email = trim($node->textContent);
            if ($email !== '') {
                $contacts[] = 'Email: ' . $email;
            }
        }

        // Detect WhatsApp / phone query links (api.whatsapp.com, wa.me, any href with phone=)
        $waNodes = $xpath->query('//a[contains(@href, "whatsapp") or contains(@href, "api.whatsapp.com") or contains(@href, "wa.me") or contains(@href, "phone=")]');
        foreach ($waNodes as $node) {
            $href = $node->getAttribute('href');
            if (!$href) {
                continue;
            }

            // Try to extract phone number from common patterns
            $phone = '';
            if (preg_match('/phone=\+?([0-9]+)/', $href, $m)) {
                $phone = $m[1];
            } elseif (preg_match('/wa\.me\/(?:\+)?([0-9]+)/', $href, $m)) {
                $phone = $m[1];
            } elseif (preg_match('/(\+?\d{9,15})/', $href, $m)) {
                $phone = preg_replace('/\D+/', '', $m[1]);
            }

            if ($phone !== '') {
                // Normalize: if 9 digits assume Portugal and add +351
                $digits = preg_replace('/\D+/', '', $phone);
                if (strlen($digits) === 9) {
                    $normalized = '+351' . $digits;
                } elseif (strlen($digits) > 9 && strpos($phone, '+') === 0) {
                    $normalized = '+' . $digits;
                } else {
                    $normalized = $digits;
                }

                $contacts[] = 'Telefone: ' . $normalized;
            }
        }

        $addressNodes = $xpath->query('//*[contains(translate(normalize-space(text()), "ENDEREÇOCONTACTOS", "endereçocontactos"), "v") and (contains(text(), "Angra") or contains(text(), "Vinha") or contains(text(), "Portugal") or contains(text(), "9700-236"))]');
        foreach ($addressNodes as $node) {
            $address = $this->sanitizeText($node->textContent);
            if ($address !== '' && stripos($address, 'tel:') === false && stripos($address, 'mailto:') === false) {
                $contacts[] = 'Morada: ' . $address;
                break;
            }
        }

        // Fallback to regex search if DOM methods didn't find enough
        $html = $dom->saveHTML();
        if (empty($contacts)) {
            $addresses = $this->extractAddressesFromText($html);
            if ($addresses !== '') {
                $contacts[] = 'Morada: ' . $addresses;
            }

            $phones = $this->extractPhonesFromText($html);
            if ($phones !== '') {
                $contacts[] = 'Telefone: ' . $phones;
            }

            $emails = $this->extractEmailsFromText($html);
            if ($emails !== '') {
                $contacts[] = 'Email: ' . $emails;
            }
        }

        return implode(' \n', array_unique($contacts));
    }

    private function extractEmailsFromText(string $text): string
    {
        if (preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $text, $matches)) {
            return implode(', ', array_unique($matches[0]));
        }

        return '';
    }

    private function extractPhonesFromText(string $text): string
    {
        if (preg_match_all('/(?:\+351\s*)?\d{3}[\s-]?\d{3}[\s-]?\d{3}/', $text, $matches)) {
            return implode(', ', array_unique($matches[0]));
        }

        return '';
    }

    private function extractAddressesFromText(string $text): string
    {
        if (preg_match('/\d{4}-\d{3}\s+[A-Za-zÀ-ÿ\s]+/u', $text, $matches)) {
            return trim($matches[0]);
        }

        return '';
    }

    private function httpGet(string $url): ?string
    {
        // Prefer cURL when available for robustness
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }

            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_USERAGENT => 'ElectroMoisés-Agent/1.0',
                CURLOPT_TIMEOUT => 600,
                CURLOPT_CONNECTTIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
            ];

            curl_setopt_array($ch, $options);
            $body = curl_exec($ch);
            $errno = curl_errno($ch);
            curl_close($ch);

            if ($body === false || $errno !== 0) {
                return null;
            }

            return $body;
        }

        // Fallback to file_get_contents when cURL is not available
        if (!ini_get('allow_url_fopen')) {
            return null;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "User-Agent: ElectroMoisés-Agent/1.0\r\n",
                'timeout' => 20,
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            return null;
        }

        return $body;
    }

    private function generate(string $prompt): string
    {
        $payload = [
            'model' => $this->model,
            'prompt' => $prompt,
            'stream' => false,
            'options' => [
                'temperature' => 0.2,
            ],
        ];

        $maxAttempts = 2;
        $attempt = 0;
        $lastError = null;

        while ($attempt < $maxAttempts) {
            $attempt++;

            // Prefer cURL when available
            if (function_exists('curl_init')) {
                $ch = curl_init($this->ollamaUrl . '/api/generate');
                if ($ch === false) {
                    $lastError = 'Não foi possível iniciar a conexão com Ollama.';
                    break;
                }

                $options = [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    // Allow more time for local Ollama model loading/response
                    CURLOPT_CONNECTTIMEOUT => 120,
                    CURLOPT_TIMEOUT => 600,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                ];

                curl_setopt_array($ch, $options);

                $response = curl_exec($ch);
                $errno = curl_errno($ch);
                $error = curl_error($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($response === false || $errno !== 0) {
                    $lastError = $error ?: 'erro desconhecido';

                    // Retry on timeout (CURLE_OPERATION_TIMEDOUT = 28)
                    if ($errno === 28 && $attempt < $maxAttempts) {
                        sleep(2);
                        continue;
                    }

                    break;
                }
            } else {
                // Fallback to file_get_contents POST
                if (!ini_get('allow_url_fopen')) {
                    $lastError = 'cURL não disponível e allow_url_fopen está desativado.';
                    break;
                }

                $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
                $context = stream_context_create([
                    'http' => [
                        'method' => 'POST',
                        'header' => "Content-Type: application/json\r\nUser-Agent: ElectroMoisés-Agent/1.0\r\n",
                        'content' => $json,
                        'timeout' => 600,
                    ],
                    'ssl' => [
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                    ],
                ]);

                $response = @file_get_contents($this->ollamaUrl . '/api/generate', false, $context);
                $errno = ($response === false) ? 1 : 0;
                $error = $errno ? 'file_get_contents POST failed' : '';
                $httpCode = 200; // best-effort: stream wrapper doesn't provide status easily

                if ($response === false) {
                    $lastError = $error ?: 'erro desconhecido';
                    break;
                }
            }

            if ($httpCode >= 400) {
                throw new RuntimeException(sprintf('Ollama retornou HTTP %d.', $httpCode));
            }

            $decoded = json_decode($response, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('Ollama retornou uma resposta JSON inválida.');
            }

            if (!empty($decoded['error'])) {
                throw new RuntimeException($decoded['error']);
            }

            return trim((string) ($decoded['response'] ?? ''));
        }

        // If we reach here there was a connection error
        $hint = "Verifica se o serviço Ollama está a correr em {$this->ollamaUrl} e se a rede permite ligações. \n" .
            "Se necessário, aumenta o timeout ou reinicia o serviço.";

        if ($lastError !== null && stripos($lastError, 'timed out') !== false) {
            throw new RuntimeException('Timeout ao ligar ao Ollama: ' . $lastError . '. ' . $hint);
        }

        throw new RuntimeException('Falha na ligação a Ollama: ' . ($lastError ?? 'erro desconhecido') . '. ' . $hint);
    }
}
