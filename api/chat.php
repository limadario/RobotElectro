<?php
// Prevent any output before JSON is sent
ob_start();

session_start();
require_once __DIR__ . '/../src/ShoppingAssistant.php';

// Clear any buffered output before sending JSON header
ob_clean();

header('Content-Type: application/json; charset=utf-8');

$input = json_decode(file_get_contents('php://input'), true);
$message = trim($input['message'] ?? '');

if ($message === '') {
    echo json_encode(['success' => false, 'error' => 'Mensagem vazia.']);
    exit;
}

$messages = $_SESSION['chat_messages'] ?? [];

$messages[] = ['role' => 'user', 'content' => $message];
// store placeholder to mirror prior behaviour
$messages[] = ['role' => 'assistant', 'content' => 'A processar...'];
$_SESSION['chat_messages'] = $messages;

$assistant = new ShoppingAssistant();
$result = ['debug' => null]; // Initialize $result to prevent undefined variable notices

try {
    $result = $assistant->chat($messages);

    if (trim($result['answer']) === '') {
        throw new RuntimeException('O assistente não retornou resposta.');
    }

    // Replace last placeholder with real answer in session
    $messages = $_SESSION['chat_messages'] ?? [];
    $messages[count($messages) - 1] = ['role' => 'assistant', 'content' => $result['answer']];
    $_SESSION['chat_messages'] = $messages;

        // Log debug info if present
        if (!empty($result['debug'])) {
            error_log('[chat.php debug] ' . print_r($result['debug'], true));
        }

        echo json_encode([
            'success' => true,
            'messages' => $messages,
            'sources' => $result['sources'] ?? [],
            'debug' => $result['debug'] ?? null,
            'extracted_text' => $result['extracted_text'] ?? '',
        ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // Replace placeholder with error message
    $messages = $_SESSION['chat_messages'] ?? [];
    $messages[count($messages) - 1] = ['role' => 'assistant', 'content' => 'Erro: ' . $e->getMessage()];
    $_SESSION['chat_messages'] = $messages;

    // Log error for debugging
    error_log('[chat.php] ' . $e->getMessage());
    if (!empty($result['debug'])) {
        error_log('[chat.php debug error] ' . print_r($result['debug'], true));
    }

    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'messages' => $messages,
        'debug' => $result['debug'] ?? null,
    ], JSON_UNESCAPED_UNICODE);
}

ob_end_flush();
