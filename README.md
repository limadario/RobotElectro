# ElectroMoisés Product Advisor

Este projeto é uma aplicação PHP para extrair informação de produtos do site `electromoises.pt`, construir contexto de produto e responder a perguntas via um modelo local Ollama.

## Objetivo

Permitir que um assistente de compras técnicas:
- consulte produtos e URLs do Electromoises,
- extraia descrição e especificações técnicas das páginas de produto,
- e gere respostas baseadas apenas nos dados extraídos.

## Estrutura do projeto

- `index.php`
  - Interface web principal do frontend.
  - Carrega scripts e envia requisições AJAX ao backend.
- `api/chat.php`
  - Endpoint HTTP JSON para processar mensagens do usuário.
  - Chama `ShoppingAssistant` e retorna `answer`, `sources` e `extracted_text`.
- `src/ShoppingAssistant.php`
  - Orquestra o fluxo de chat.
  - Cria prompts e delega buscas/extracção para `ProductAdvisor`.
- `src/ProductAdvisor.php`
  - Realiza scraping do Electromoises.
  - Faz fetch de HTML via `curl_init()`, `file_get_contents()` ou fallback `curl.exe` no Windows.
  - Parseia resultados de busca e páginas de produto com `DOMDocument`/`DOMXPath`.

## Fluxo técnico

1. O browser envia uma pergunta para `api/chat.php`.
2. `chat.php` adiciona a mensagem à sessão e chama `ShoppingAssistant::chat()`.
3. `ShoppingAssistant` usa `ProductAdvisor` para localizar URLs de produtos e extrair texto relevante.
4. `ShoppingAssistant` monta um prompt de conversa seguro e envia ao Ollama.
5. A resposta é devolvida ao frontend com referências e texto extraído.

## Dependências

- PHP 8+
- Ollama instalado localmente
- Modelo Ollama configurado e disponível (por exemplo, `qwen3:14B`)

## Como executar

1. Inicie o serviço Ollama localmente.
2. A partir da raiz do projeto, execute:
   ```powershell
   php -S 127.0.0.1:8000 -t .
   ```
3. Abra `http://127.0.0.1:8000/` no navegador.

## Notas importantes

- A extração depende do HTML atual do Electromoises; alterações no site podem exigir ajustes no parser.
- `ProductAdvisor` implementa vários métodos de fetch HTTP para suportar ambientes Windows com PHP sem `curl_init()`.
- A aplicação foi desenhada para usar apenas dados extraídos e evitar invenção de especificações.
