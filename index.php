<?php
session_start();
require_once __DIR__ . '/src/ShoppingAssistant.php';

$assistant = new ShoppingAssistant();
$messages = $_SESSION['chat_messages'] ?? [];
$error = '';
$userInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userMessage = trim($_POST['message'] ?? '');
    $userInput = $userMessage;

    if ($userMessage === '') {
        $error = 'Escreve uma mensagem para o assistente.';
    } else {
        // Append user message and a placeholder assistant message so user sees immediate feedback
        $messages[] = ['role' => 'user', 'content' => $userMessage];
        // placeholder to show loading state and to be replaced with actual answer or error
        $messages[] = ['role' => 'assistant', 'content' => 'A processar...'];
        $_SESSION['chat_messages'] = $messages;

        try {
            $result = $assistant->chat($messages);
            if (trim($result['answer']) === '') {
                throw new RuntimeException('O assistente não retornou resposta. Tenta novamente.');
            }

            // Replace the placeholder assistant message with the real answer
            $messages[count($messages) - 1] = ['role' => 'assistant', 'content' => $result['answer']];
            $_SESSION['chat_messages'] = $messages;
            $userInput = '';
        } catch (Throwable $e) {
            // Replace placeholder with an error message so it's visible in chat
            $messages[count($messages) - 1] = ['role' => 'assistant', 'content' => 'Erro: ' . $e->getMessage()];
            $_SESSION['chat_messages'] = $messages;
            $error = $e->getMessage();
        }
    }
}

if (isset($_GET['reset'])) {
    unset($_SESSION['chat_messages']);
    $messages = [];
}
?>
<!doctype html>
<html lang="pt">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Eletromoises</title>
    <style>
        :root {
            --bg: #f7f9fb;
            --panel: #ffffff;
            --surface: #f8fafc;
            --border: #e6e9ef;
            --text: #0f1724;
            --muted: #6b7280;
            --accent: #16a34a;
            --accent-strong: #15803d;
            --success: #16a34a;
        }

        /* Dark mode variables applied when <body class="dark"> is present */
        body.dark{
            --bg: #0b1220;
            --panel: #071025;
            --surface: #071428;
            --border: #122030;
            --text: #e6eef8;
            --muted: #9aa6b2;
            --accent: #34d399;
            --accent-strong: #10b981;
            --success: #16a34a;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box
        }

        html,
        body {
            height: 100%
        }

        body {
            font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 24px;
            line-height: 1.5;
        }

        .shell {
            max-width: 1100px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 24px;
            min-height: 100vh;
                padding: 10px 14px;
                border-radius: 18px;
                line-height: 1.55;
                font-size: 0.98rem;
                letter-spacing: 0.01em;
                display: inline-flex;
                align-items: center;
                justify-content: flex-start;

        .sidebar,
        .main-panel {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 12px
        }

        .sidebar {
            padding: 20px;
            position: sticky;
            top: 24px
        }

        .brand {
            display: flex;
            gap: 12px;
            align-items: center;
            margin-bottom: 18px
        }

        .brand-icon {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            background: linear-gradient(180deg, var(--accent), var(--accent-strong));
            color: #fff
        }

        .brand h2 {
            margin: 0;
            font-size: 1.05rem
        }

        .brand p {
            margin: 3px 0 0;
            color: var(--muted);
            font-size: 0.92rem
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.08);
            color: var(--accent);
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 18px
        }

        .source-card {
            padding: 16px;
            margin-bottom: 14px;
            background: var(--surface);
            border-radius: 10px
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px
        }

        .card-header h3 {
            margin: 0;
            font-size: 0.86rem;
            color: var(--text);
            text-transform: uppercase;
            letter-spacing: 0.06em
        }

        .source-card p {
            margin: 0 0 8px;
            color: var(--muted);
            font-size: 0.92rem
        }

        .source-card a {
            color: var(--accent);
            text-decoration: none;
            display: block;
            font-size: 0.92rem
        }

        .main-panel {
            padding: 22px
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 18px
        }
        .header-actions{display:flex;gap:8px;align-items:center}

        .eyebrow {
            margin: 0 0 6px;
            color: var(--accent);
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.14em
        }

        h1 {
            margin: 0;
            font-size: 1.5rem
        }

        .muted {
            color: var(--muted);
            font-size: 0.95rem;
            margin-top: 6px
        }

        .link {
            color: var(--accent);
            text-decoration: none;
            font-weight: 600;
            border-radius: 8px;
            padding: 8px 12px;
            border: 1px solid transparent
        }

        .link:hover {
            background: rgba(37, 99, 235, 0.04)
        }

        #theme-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px;
            line-height: 1;
            cursor: pointer;
            color: var(--accent);
            background: transparent
        }

        #theme-toggle:hover {
            background: rgba(37, 99, 235, 0.04)
        }

        .theme-toggle-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.1rem;
            height: 1.1rem;
            color: inherit
        }

        .theme-toggle-icon svg {
            display: block;
            width: 100%;
            height: 100%;
            color: inherit;
            stroke: currentColor;
            fill: none
        }

        .hero {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 18px;
            border-radius: 10px;
            background: transparent;
            border: 1px solid var(--border);
            margin-bottom: 18px
        }

        .hero strong {
            display: block;
            margin-bottom: 6px
        }

        .hero p {
            margin: 0;
            color: var(--muted)
        }

        .chat {
            min-height: 420px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding-right: 6px
        }

        .message-row {
            display: flex;
            gap: 12px;
            align-items: flex-end;
            animation: fadeUp .18s ease both
        }

        .message-row.user {
            justify-content: flex-end
        }

        .avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            background: var(--panel);
            border: 1px solid var(--border)
        }

        .avatar.assistant {
            background: linear-gradient(180deg, rgba(16,163,64,0.06), rgba(16,163,64,0.03));
            color: var(--accent);
        }

        .avatar.assistant svg .eye { transform-origin: center; transition: transform 120ms ease-in-out; }
        @keyframes blink {
            0%, 68%, 100% { transform: scaleY(1); }
            70%, 72% { transform: scaleY(0.12); }
        }
        .avatar.assistant.blinking svg .eye { animation: blink 0.22s linear 1; }
        @media (prefers-reduced-motion: reduce) { .avatar.assistant.blinking svg .eye { animation: none; } }

        body.dark .avatar.assistant {
            background: linear-gradient(180deg, rgba(16,163,64,0.12), rgba(16,163,64,0.06));
            color: var(--accent-strong);
        }

        /* Hover micro-interaction for assistant avatar */
        .avatar.assistant {
            transition: transform 180ms ease, box-shadow 180ms ease;
        }
        .avatar.assistant:hover {
            transform: translateY(-2px) scale(1.06);
            box-shadow: 0 8px 20px rgba(16,163,64,0.12);
        }

        /* Entrance animation for message rows */
        .message-row.enter { animation: msg-enter 260ms cubic-bezier(.2,.9,.2,1) both; }
        @keyframes msg-enter {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (prefers-reduced-motion: reduce) { .message-row.enter { animation: none; } }

        .avatar.user {
            background: var(--accent);
            color: #fff
        }

        .bubble {
            max-width: 68ch;
            padding: 10px 14px;
            border-radius: 18px;
            white-space: pre-wrap;
            font-size: 0.98rem;
            line-height: 1.55;
            letter-spacing: 0.01em;
            display: inline-flex;
            align-items: center;
            justify-content: flex-start;
        }

        .bubble.assistant {
            background: var(--surface);
            color: var(--text);
            border: 1px solid var(--border)
        }

        .bubble.user {
            background: var(--accent);
            color: #fff
        }

        form {
            display: flex;
            gap: 12px;
            padding: 14px;
            border-radius: 10px;
            border: 1px solid var(--border);
            align-items: center
        }

        .form-meta {
            display: flex;
            align-items: center;
            gap: 12px
        }

        .timer {
            color: var(--muted);
            font-variant-numeric: tabular-nums
        }

        input {
            flex: 1;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--panel);
            color: var(--text);
            font-size: 1rem
        }

        input::placeholder {
            color: var(--muted)
        }

        button {
            padding: 10px 14px;
            border-radius: 8px;
            border: none;
            background: var(--accent);
            color: #fff;
            cursor: pointer;
            font-weight: 700
        }

        button:hover {
            filter: brightness(.98)
        }

        .error {
            padding: 12px;
            border-radius: 8px;
            background: #fff4f4;
            border: 1px solid #f8d7da;
            color: #7f1d1d
        }

        #debug-info {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            display: none;
            margin-top: 8px;
            padding: 8px;
            border-radius: 8px;
            background: rgba(0,0,0,0.06);
            color: var(--muted);
            font-size: 0.85rem;
            overflow: auto;
            max-height: 160px;
        }

        #extracted-text{
            margin-top:0;padding:12px;border-radius:14px;background:var(--surface);color:var(--text);font-size:0.92rem;white-space:pre-wrap;word-break:break-word;max-height:220px;overflow:auto
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(6px)
            }

            to {
                opacity: 1;
                transform: translateY(0)
            }
        }

        @media (max-width:760px) {
            .shell {
                grid-template-columns: 1fr;
                padding: 16px
            }

            .sidebar {
                position: relative;
                top: auto
            }

            .main-panel {
                padding: 16px
            }
        }
    </style>
</head>

<body>
    <div class="shell">
        <aside class="sidebar">
            <div class="brand">
                <div class="brand-icon">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 5h16v2H4V5Zm0 6h16v2H4v-2Zm0 6h16v2H4v-2Z" fill="currentColor" />
                    </svg>
                </div>
                <div>
                    <h2>Eletromoises</h2>
                    <p class="muted">Dúvidas e recomendações</p>
                </div>
            </div>
            <div class="status-pill"><span class="status-dot"></span>Ollama pronto</div>
            <div class="source-card">
                <div class="card-header">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 5h16v2H4V5Zm0 6h16v2H4v-2Zm0 6h16v2H4v-2Z" fill="currentColor" />
                    </svg>
                    <h3>Sites pesquisados</h3>
                </div>
                <p>O assistente mostra abaixo as URLs reais de onde obteve informação:</p>
                <div id="source-list">
                    <p class="source-empty">Nenhuma pesquisa ainda.</p>
                </div>
                <pre id="debug-info"></pre>
            </div>
            <div class="source-card" id="extracted-text-card" style="display:none;">
                <div class="card-header">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 4h16v4H4V4Zm0 7h16v4H4v-4Zm0 7h16v2H4v-2Z" fill="currentColor" />
                    </svg>
                    <h3>Texto extraído</h3>
                </div>
                <p>Conteúdo extraído do sítio oficial da Electromoises:</p>
                <pre id="extracted-text"></pre>
            </div>
        </aside>

        <main class="main-panel">
            <div class="header">
                <div>
                    <p class="eyebrow">AI assistant</p>
                    <h1>Eletromoises</h1>
                    <p class="muted">Dúvidas e recomendações</p>
                </div>
                <div class="header-actions">
                    <button id="theme-toggle" class="link" type="button" aria-pressed="false" title="Alternar tema" aria-label="Alternar tema">
                        <span class="theme-toggle-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z" />
                            </svg>
                        </span>
                    </button>
                    <a class="link" href="?reset=1">Limpar conversa</a>
                </div>
            </div>

            <div class="hero">
                <div>
                    <strong>Planeado para devs e shoppers de tecnologia</strong>
                    <p>Compare preços, specs e uso real em segundos.</p>
                </div>
                <div class="hero-badge">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 2L8 11h4l-1 9 8-10h-4l1-8z" fill="currentColor" />
                    </svg>
                    Respostas rápidas
                </div>
            </div>

            <div id="chat" class="chat">
                <?php if (empty($messages)): ?>
                    <div class="message-row assistant">
                        <div class="avatar assistant" aria-label="Assistente">
                                <svg viewBox="0 0 24 24" aria-hidden="true" role="img">
                                    <rect x="5.5" y="4.5" width="13" height="11" rx="2.2" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />
                                    <circle class="eye" cx="9" cy="9" r="0.9" fill="currentColor" />
                                    <circle class="eye" cx="15" cy="9" r="0.9" fill="currentColor" />
                                    <path d="M8.8 15h6.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
                                    <rect x="10.4" y="1.8" width="3.2" height="1.6" rx="0.6" fill="currentColor" />
                                </svg>
                            </div>
                                <div class="bubble assistant">Olá! Em que posso ajudar?</div>
                            </div>
                        <?php endif; ?>

                <?php foreach ($messages as $message): ?>
                    <div class="message-row <?= $message['role'] === 'user' ? 'user' : 'assistant' ?>">
                        <?php if ($message['role'] === 'assistant'): ?>
                            <div class="avatar assistant" aria-label="Assistente">
                                <svg viewBox="0 0 24 24" aria-hidden="true" role="img">
                                    <rect x="5.5" y="4.5" width="13" height="11" rx="2.2" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />
                                    <circle class="eye" cx="9" cy="9" r="0.9" fill="currentColor" />
                                    <circle class="eye" cx="15" cy="9" r="0.9" fill="currentColor" />
                                    <path d="M8.8 15h6.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
                                    <rect x="10.4" y="1.8" width="3.2" height="1.6" rx="0.6" fill="currentColor" />
                                </svg>
                            </div>
                            <div class="bubble assistant">
                                <?= htmlspecialchars($message['content']) ?>
                            </div>
                        <?php else: ?>
                            <div class="bubble user">
                                <?= htmlspecialchars($message['content']) ?>
                            </div>
                            <div class="avatar user" aria-label="Usuário">
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M12 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm0 2c-3.3 0-6 1.7-6 4v1h12v-1c0-2.3-2.7-4-6-4Z" fill="currentColor" />
                                </svg>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($error !== ''): ?>
                <div id="error" class="error"><?= htmlspecialchars($error) ?></div>
            <?php else: ?>
                <div id="error" style="display:none"></div>
            <?php endif; ?>

            <form id="chat-form" method="post">
                <div class="form-meta">
                    <div id="timer" class="timer" aria-live="polite" style="display:none">00:00:00</div>
                    <button id="send-button" type="submit">Enviar</button>
                </div>
                <input id="message-input" type="text" name="message" value="<?= htmlspecialchars($userInput) ?>" placeholder="Ex.: Queres um portátil bom para programar e estudar?" autocomplete="off">
            </form>
        </main>
    </div>

    <script>
        // Fill quick prompts into input
        document.querySelectorAll('[data-prompt]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.querySelector('#message-input');
                if (input) {
                    input.value = button.dataset.prompt;
                    input.focus();
                }
            });
        });

        // Theme toggle: persist choice in localStorage
        (function(){
            const btn = document.getElementById('theme-toggle');
            const icon = btn ? btn.querySelector('.theme-toggle-icon') : null;
            const moonIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z" /></svg>';
            const sunIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4.5" /><path d="M12 2.5v2.25M12 19.25v2.25M4.75 4.75l1.6 1.6M17.65 17.65l1.6 1.6M2.5 12h2.25M19.25 12h2.25M4.75 19.25l1.6-1.6M17.65 6.35l1.6-1.6" /></svg>';

            function applyTheme(theme){
                if(theme === 'dark'){
                    document.body.classList.add('dark');
                    if(icon) { icon.innerHTML = sunIcon; }
                    if(btn) { btn.setAttribute('aria-pressed','true'); }
                } else {
                    document.body.classList.remove('dark');
                    if(icon) { icon.innerHTML = moonIcon; }
                    if(btn) { btn.setAttribute('aria-pressed','false'); }
                }
                try{ localStorage.setItem('theme', theme); }catch(e){/* ignore */}
            }

            try{
                const saved = localStorage.getItem('theme');
                if(saved === 'dark') applyTheme('dark');
            }catch(e){/* ignore */}

            if(btn){
                btn.addEventListener('click', () => {
                    const isDark = document.body.classList.contains('dark');
                    applyTheme(isDark ? 'light' : 'dark');
                });
            }
        })();

        // Helper to render messages array returned by server
        function renderMessages(messages) {
            const chat = document.getElementById('chat');
            if (!chat) return;
            chat.innerHTML = '';

            const robotSvg = `
                <svg viewBox="0 0 24 24" aria-hidden="true" role="img">
                    <rect x="5.5" y="4.5" width="13" height="11" rx="2.2" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />
                    <circle class="eye" cx="9" cy="9" r="0.9" fill="currentColor" />
                    <circle class="eye" cx="15" cy="9" r="0.9" fill="currentColor" />
                    <path d="M8.8 15h6.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
                    <rect x="10.4" y="1.8" width="3.2" height="1.6" rx="0.6" fill="currentColor" />
                </svg>`;

            const userSvg = `
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm0 2c-3.3 0-6 1.7-6 4v1h12v-1c0-2.3-2.7-4-6-4Z" fill="currentColor" />
                </svg>`;

            if (!messages || messages.length === 0) {
                chat.innerHTML = `
                    <div class="message-row assistant">
                        <div class="avatar assistant" aria-label="Assistente">${robotSvg}</div>
                        <div class="bubble assistant">Olá! Em que posso ajudar?</div>
                    </div>`;
                const first = chat.querySelector('.message-row');
                if (first) { first.classList.add('enter'); setTimeout(() => first.classList.remove('enter'), 420); }
                return;
            }

            messages.forEach((m) => {
                if (m.role === 'assistant') {
                    chat.insertAdjacentHTML('beforeend', `
                        <div class="message-row assistant">
                            <div class="avatar assistant" aria-label="Assistente">${robotSvg}</div>
                            <div class="bubble assistant">${escapeHtml(m.content)}</div>
                        </div>
                    `);
                    { const added = chat.lastElementChild; if (added) { added.classList.add('enter'); setTimeout(()=> added.classList.remove('enter'), 420); } }
                } else {
                    chat.insertAdjacentHTML('beforeend', `
                        <div class="message-row user">
                            <div class="bubble user">${escapeHtml(m.content)}</div>
                            <div class="avatar user" aria-label="Usuário">${userSvg}</div>
                        </div>
                    `);
                    { const added = chat.lastElementChild; if (added) { added.classList.add('enter'); setTimeout(()=> added.classList.remove('enter'), 420); } }
                }
            });
        }

        // subtle periodic blink for assistant avatars (respects reduced motion)
        (function(){
            if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            setInterval(() => {
                document.querySelectorAll('.avatar.assistant').forEach(a => {
                    a.classList.add('blinking');
                    setTimeout(() => a.classList.remove('blinking'), 260);
                });
            }, 4200 + Math.floor(Math.random() * 2500));
        })();

        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;')
                .replace(/\n/g, '<br>');
        }

        function formatTimer(seconds) {
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            const secs = seconds % 60;
            return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
        }

        function renderSources(sources) {
            const container = document.getElementById('source-list');
            if (!container) return;
            container.innerHTML = '';

            if (!sources || sources.length === 0) {
                container.innerHTML = '<p class="source-empty">Nenhuma URL foi usada nesta pesquisa.</p>';
                return;
            }

            sources.forEach((source) => {
                const safeUrl = escapeHtml(source);
                container.insertAdjacentHTML('beforeend', `<a href="${safeUrl}" target="_blank" rel="noreferrer">${safeUrl}</a>`);
            });
        }

        function renderExtractedText(text) {
            const card = document.getElementById('extracted-text-card');
            const content = document.getElementById('extracted-text');
            if (!card || !content) return;

            if (!text || text.trim() === '') {
                card.style.display = 'none';
                content.textContent = '';
                return;
            }

            card.style.display = 'block';
            content.textContent = text;
        }

        // Handle form submit via fetch to avoid full page reload
        document.getElementById('chat-form').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const input = document.getElementById('message-input');
            const button = document.getElementById('send-button');
            const errorBox = document.getElementById('error');

            if (!input || !button) return;
            const text = input.value.trim();
            if (text === '') {
                if (errorBox) {
                    errorBox.style.display = 'block';
                    errorBox.textContent = 'Escreve uma mensagem para o assistente.';
                }
                return;
            }

            // Optimistically render user message + placeholder
            const chat = document.getElementById('chat');
            chat.insertAdjacentHTML('beforeend', `
                <div class="message-row user">
                    <div class="bubble user">${escapeHtml(text)}</div>
                    <div class="avatar user" aria-label="Usuário">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm0 2c-3.3 0-6 1.7-6 4v1h12v-1c0-2.3-2.7-4-6-4Z" fill="currentColor" />
                        </svg>
                    </div>
                </div>
            `);
            { const added = chat.lastElementChild; if (added) { added.classList.add('enter'); setTimeout(()=> added.classList.remove('enter'), 420); } }
            chat.insertAdjacentHTML('beforeend', `
                <div class="message-row assistant">
                    <div class="avatar assistant" aria-label="Assistente">
                        <svg viewBox="0 0 24 24" aria-hidden="true" role="img">
                            <rect x="5.5" y="4.5" width="13" height="11" rx="2.2" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />
                            <circle class="eye" cx="9" cy="9" r="0.9" fill="currentColor" />
                            <circle class="eye" cx="15" cy="9" r="0.9" fill="currentColor" />
                            <path d="M8.8 15h6.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" />
                            <rect x="10.4" y="1.8" width="3.2" height="1.6" rx="0.6" fill="currentColor" />
                        </svg>
                    </div>
                    <div class="bubble assistant">A processar...</div>
                </div>
            `);
            { const added = chat.lastElementChild; if (added) { added.classList.add('enter'); setTimeout(()=> added.classList.remove('enter'), 420); } }

            button.disabled = true;
            if (errorBox) {
                errorBox.style.display = 'none';
            }
            const timer = document.getElementById('timer');
            let seconds = 0;
            let timerInterval = null;

            if (timer) {
                timer.style.display = 'inline-block';
                timer.textContent = '00:00:00';
                timerInterval = setInterval(() => {
                    seconds += 1;
                    timer.textContent = formatTimer(seconds);
                }, 1000);
            }

            try {
                const resp = await fetch('api/chat.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        message: text
                    }),
                });

                if (!resp.ok) {
                    throw new Error('Erro na resposta do servidor');
                }

                const data = await resp.json();
                if (data.success) {
                    renderMessages(data.messages || []);
                    renderSources(data.sources || []);
                    renderExtractedText(data.extracted_text || '');
                    // Show debug info in console and on page for easier inspection
                    if (data.debug) {
                        try {
                            console.debug('assistant debug:', data.debug);
                            const dbg = document.getElementById('debug-info');
                            if (dbg) {
                                dbg.textContent = JSON.stringify(data.debug, null, 2);
                                dbg.style.display = 'block';
                            }
                        } catch (e) {
                            // ignore
                        }
                    }

                    input.value = '';
                } else {
                    if (errorBox) {
                        errorBox.style.display = 'block';
                        errorBox.textContent = data.error || 'Erro desconhecido';
                    }
                }
            } catch (err) {
                if (errorBox) {
                    errorBox.style.display = 'block';
                    errorBox.textContent = err.message || String(err);
                }
            } finally {
                if (timerInterval) {
                    clearInterval(timerInterval);
                }
                if (timer) {
                    timer.textContent = formatTimer(seconds);
                }
                button.disabled = false;
            }
        });
    </script>
</body>

</html>