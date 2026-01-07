<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// Habilita log para debug
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

if (!isset($_GET['id'])) {
    echo json_encode(['error' => 'ID não fornecido']);
    exit;
}

$id = $_GET['id'];

// Remove qualquer caractere especial ou espaço do ID
$id = trim($id);
$id = preg_replace('/[^a-zA-Z0-9\-]/', '', $id);

// Configurações da API Paradise
$apiUrl = 'https://multi.paradisepags.com/api/v1/query.php?action=get_transaction&id=' . urlencode($id);
$apiKey = 'sk_ba75eae69ab96fbe4dc07c1863096da6d7e8f76ed88f8bc09b4dc38d3eb34c9a';

// 1. Verifica PRIMEIRO se existe arquivo local do webhook (comunicação direta)
// Verifica em múltiplos locais possíveis para garantir que encontra o arquivo
// independentemente de onde o script está rodando (raiz ou subpasta)
$possiblePaths = [
    __DIR__ . "/transactions/{$id}.json",       // ./transactions/ID.json
    dirname(__DIR__) . "/transactions/{$id}.json" // ../transactions/ID.json
];

$localStatusFile = null;
$checkedPaths = [];

foreach ($possiblePaths as $path) {
    if (function_exists('opcache_invalidate')) {
        opcache_invalidate($path, true);
    }
    clearstatcache(true, $path);
    if (file_exists($path)) {
        $localStatusFile = $path;
        break;
    }
    $checkedPaths[] = $path;
}

// Se não encontrou em nenhum, define o primeiro para logs de erro padrão
if (!$localStatusFile) {
    $localStatusFile = $possiblePaths[0]; // Para manter compatibilidade com logs abaixo
}

error_log("[Verificar] 🔍 ID solicitado: " . $id);
error_log("[Verificar] 🔍 Caminho resolvido: " . ($localStatusFile ?: 'Nenhum'));

if ($localStatusFile && file_exists($localStatusFile)) {
    // Tenta ler o arquivo sem cache
    if (function_exists('opcache_invalidate')) {
        opcache_invalidate($localStatusFile, true);
    }
    clearstatcache(true, $localStatusFile);

    $content = file_get_contents($localStatusFile);
    error_log("[Verificar] 📂 Arquivo encontrado em {$localStatusFile}. Conteúdo: " . substr($content, 0, 200));

    $localData = json_decode($content, true);

    if ($localData && isset($localData['status'])) {
        error_log("[Verificar] ✅ Status local lido: " . $localData['status']);

        // Retorna o status local (seja ele qual for, pois é o mais atualizado pelo webhook)
        echo json_encode([
            'success' => true,
            'status' => $localData['status'],
            'origin' => 'webhook',
            'transaction_id' => $id,
            'source' => 'webhook_local_file',
            'debug' => [
                'checked_file' => $localStatusFile,
                'checked_paths' => $checkedPaths,
                'file_exists' => true,
                'content_preview' => substr($content, 0, 50),
                'timestamp' => date('H:i:s'), // Debug de hora para confirmar atualização
                'file_mtime' => date('H:i:s', filemtime($localStatusFile)) // Debug de modificação arquivo
            ],
            'data' => [
                'payment_status' => $localData['status'],
                'mangofy_data' => [
                    'payment_status' => $localData['status'],
                    'payment_code' => $id
                ]
            ]
        ]);
        exit;
    } else {
        error_log("[Verificar] ⚠️ Arquivo existe mas JSON inválido ou sem status");
    }
} else {
    // Tenta listar o diretório para debug na resposta da API
    // Tenta listar do parent se o local falhar, para ter mais contexto
    $dirFiles = [];
    $debugDir = __DIR__ . '/transactions';

    if (!is_dir($debugDir)) {
        $debugDir = dirname(__DIR__) . '/transactions';
    }

    if (is_dir($debugDir)) {
        $dirFiles = array_slice(scandir($debugDir), 0, 10);
    }

    error_log("[Verificar] ❌ Arquivo local NÃO encontrado. Verificou: " . implode(' | ', $checkedPaths));
}

try {
    // Consulta a API da Paradise
    error_log("[Verificar] ☁️ Consultando API Paradise...");
    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-API-Key: ' . $apiKey,
        'Content-Type: application/json'
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    error_log("[Verificar] 📊 HTTP Status Code Paradise: " . $httpCode);
    error_log("[Verificar] 📄 Resposta Paradise: " . $response);

    if ($httpCode === 200 && !$curlError) {
        $paradise_data = json_decode($response, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            // A resposta da Paradise no GET/query transaction by ID retorna o objeto direto
            // Ex: { "id": 158, "status": "pending", ... }

            if (isset($paradise_data['status'])) {
                echo json_encode([
                    'success' => true,
                    // Mapeia para o que o frontend espera. Se approved -> approved, etc.
                    'status' => $paradise_data['status'],
                    'transaction_id' => $paradise_data['id'] ?? $id,
                    'source' => 'api_fallback',
                    'debug' => [
                        'checked_paths' => $checkedPaths,
                        'file_exists' => false,
                        'dir_files_sample' => isset($dirFiles) ? $dirFiles : []
                    ],
                    'data' => [
                        'amount' => $paradise_data['amount'] ?? 0,
                        'payment_status' => $paradise_data['status'],
                        // Mantém a chave mangofy_data por compatibilidade com o frontend antigo upsell6.html que acessa result.data.mangofy_data.data.payment_status (sim, bizarro)
                        // Frontend acessa: result.data.mangofy_data.data.payment_status
                        // Então precisamos emular essa estrutura
                        'mangofy_data' => [
                            'data' => [
                                'payment_status' => $paradise_data['status'],
                                'payment_code' => $paradise_data['id']
                            ]
                        ]
                    ]
                ]);
                exit;
            }
        }
    }

    // Se houve erro na API ou resposta inválida
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => 'Não foi possível verificar o status na API: ' . ($curlError ?: 'Resposta inválida')
    ]);

} catch (Exception $e) {
    error_log("[Verificar] ❌ Erro: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => 'Erro ao verificar o status do pagamento'
    ]);
}
?>