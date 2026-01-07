<?php
header('Content-Type: application/json');

// Habilita o log de erros
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

function custom_log($msg, $type = 'INFO')
{
    $logfile = __DIR__ . '/webhook_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    $separator = str_repeat('=', 60);
    $formatted = "\n$separator\n[$timestamp] [$type] $msg\n$separator\n";
    file_put_contents($logfile, $formatted, FILE_APPEND);
    error_log("[$type] $msg");
}

// Recebe o payload do webhook
$payload = file_get_contents('php://input');
$event = json_decode($payload, true);

// Log do payload recebido
custom_log("🔄 Iniciando processamento do webhook");
custom_log("📦 Payload recebido: " . $payload);

// Normalização dos dados do payload da Paradise
// Exemplo: {"transaction_id": "469", "status": "approved", ...}
$paymentId = $event['transaction_id'] ?? null;
$status = $event['status'] ?? null;

// Verifica se o payload é válido
if (!$paymentId || !$status) {
    custom_log("❌ Payload inválido recebido. Campos necessários não encontrados", 'ERROR');
    custom_log("🔍 Campos disponíveis: " . print_r(array_keys($event ?? []), true), 'DEBUG');
    http_response_code(400);
    echo json_encode(['error' => 'Payload inválido']);
    exit;
}

function getUpsellTitle($valor)
{
    // Mapeamento de valores para nomes de upsell
    switch ($valor) {
        case 3990:
            return 'Upsell 1';
        case 1970:
            return 'Upsell 2';
        case 1790:
            return 'Upsell 3';
        case 3980:
            return 'Upsell 5';
        case 2490:
            return 'Upsell 4';
        case 1890:
            return 'Upsell 6';
        case 6190:
            return 'Liberação de Benefício'; // Valor original do checkout
        case 2790:
            return 'Taxa de Verificação'; // Valor padrão do checkoutup
        default:
            return 'Produto ' . ($valor / 100); // Para outros valores não mapeados
    }
}

try {
    error_log("[Webhook] ℹ️ Processando pagamento ID: " . $paymentId . " com status: " . $status);

    // Conecta ao SQLite
    $dbPath = __DIR__ . '/database.sqlite';
    $db = new PDO("sqlite:$dbPath");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    custom_log("[Webhook] ✅ Conexão com banco de dados estabelecida");

    // Atualiza o status do pagamento no banco de dados
    $stmt = $db->prepare("UPDATE pedidos SET status = :status, updated_at = :updated_at WHERE transaction_id = :transaction_id");

    // Normaliza o status para o formato do banco
    $novoStatus = (strtolower($status) === 'approved' || $status === 'APPROVED') ? 'paid' : $status;
    custom_log("🔄 Atualizando status para: " . $novoStatus);

    $result = $stmt->execute([
        'status' => $novoStatus,
        'updated_at' => date('c'),
        'transaction_id' => $paymentId
    ]);

    if ($stmt->rowCount() === 0) {
        custom_log("⚠️ Nenhum pedido encontrado com o ID: " . $paymentId, 'WARNING');
        custom_log("🔍 Verificando se o pedido existe no banco...", 'DEBUG');

        // Verifica se o pedido existe
        $checkStmt = $db->prepare("SELECT * FROM pedidos WHERE transaction_id = :transaction_id");
        $checkStmt->execute(['transaction_id' => $paymentId]);
        $pedidoExiste = $checkStmt->fetch();

        if ($pedidoExiste) {
            error_log("[Webhook] ℹ️ Pedido encontrado mas status não foi alterado. Status atual: " . $pedidoExiste['status']);
        } else {
            error_log("[Webhook] ❌ Pedido não existe no banco de dados");
        }

        http_response_code(404);
        echo json_encode(['error' => 'Pedido não encontrado']);
        exit;
    }

    error_log("[Webhook] ✅ Status atualizado com sucesso no banco de dados");

    // Responde imediatamente ao webhook
    http_response_code(200);
    echo json_encode(['success' => true]);

    // Fecha a conexão com o cliente
    if (function_exists('fastcgi_finish_request')) {
        error_log("[Webhook] 📤 Fechando conexão com o cliente via fastcgi_finish_request");
        fastcgi_finish_request();
    } else {
        error_log("[Webhook] ⚠️ fastcgi_finish_request não disponível");
    }

    // Continua o processamento em background
    if (strtolower($status) === 'approved') {
        error_log("[Webhook] ✅ Pagamento aprovado, iniciando processamento em background");

        // Busca os dados do pedido
        $stmt = $db->prepare("SELECT * FROM pedidos WHERE transaction_id = :transaction_id");
        $stmt->execute(['transaction_id' => $paymentId]);
        $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($pedido) {
            error_log("[Webhook] ✅ Dados do pedido recuperados do banco");
            error_log("[Webhook] 📊 Dados do pedido: " . print_r($pedido, true));

            // Decodifica os parâmetros UTM do banco
            $utmParams = json_decode($pedido['utm_params'], true);
            error_log("[Webhook] 📊 UTM Params brutos do banco: " . print_r($utmParams, true));

            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log("[Webhook] ⚠️ Erro ao decodificar UTM params: " . json_last_error_msg());
            }

            // Extrai os parâmetros UTM, garantindo que todos os campos necessários existam
            $trackingParameters = [
                'src' => $utmParams['utm_source'] ?? null,
                'sck' => $utmParams['sck'] ?? null,
                'utm_source' => $utmParams['utm_source'] ?? null,
                'utm_campaign' => $utmParams['utm_campaign'] ?? null,
                'utm_medium' => $utmParams['utm_medium'] ?? null,
                'utm_content' => $utmParams['utm_content'] ?? null,
                'utm_term' => $utmParams['utm_term'] ?? null,
                'fbclid' => $utmParams['fbclid'] ?? null,
                'gclid' => $utmParams['gclid'] ?? null,
                'ttclid' => $utmParams['ttclid'] ?? null,
                'xcod' => $utmParams['xcod'] ?? null
            ];

            // Remove valores null para manter apenas os parâmetros que existem
            $trackingParameters = array_filter($trackingParameters, function ($value) {
                return $value !== null;
            });

            error_log("[Webhook] 📊 Tracking Parameters processados: " . print_r($trackingParameters, true));

            // Obtém o título do produto baseado no valor
            $produtoTitulo = getUpsellTitle($pedido['valor']);
            error_log("[Webhook] 🏷️ Título do produto baseado no valor {$pedido['valor']}: " . $produtoTitulo);

            $utmifyData = [
                'orderId' => $paymentId,
                'platform' => 'Paradise',
                'paymentMethod' => 'pix',
                'status' => 'paid',
                'createdAt' => $pedido['created_at'],
                'approvedDate' => date('Y-m-d H:i:s'),
                'paidAt' => date('Y-m-d H:i:s'),
                'refundedAt' => null,
                'customer' => [
                    'name' => $pedido['nome'],
                    'email' => $pedido['email'],
                    'phone' => null,
                    'document' => [
                        'number' => $pedido['cpf'],
                        'type' => 'CPF'
                    ],
                    'country' => 'BR',
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? null
                ],
                'items' => [
                    [
                        'id' => uniqid('PROD_'),
                        'title' => $produtoTitulo,
                        'quantity' => 1,
                        'unitPrice' => $pedido['valor']
                    ]
                ],
                'amount' => $pedido['valor'],
                'fee' => [
                    'fixedAmount' => 0,
                    'netAmount' => $pedido['valor']
                ],
                'trackingParameters' => $trackingParameters,
                'isTest' => false
            ];

            error_log("[Webhook] 📦 Payload completo para utmify: " . json_encode($utmifyData));

            // Envia para utmify.php
            error_log("[Webhook] 📡 Iniciando comunicação com utmify.php");

            try {
                // Valida os dados antes de enviar
                $jsonValidation = json_encode($utmifyData);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    error_log("[Webhook] ❌ Erro ao codificar JSON para utmify: " . json_last_error_msg());
                    throw new Exception("Erro na codificação JSON: " . json_last_error_msg());
                }

                error_log("[Webhook] 🔍 JSON válido gerado: " . $jsonValidation);
                error_log("[Webhook] 🔍 Tamanho do JSON: " . strlen($jsonValidation) . " bytes");

                // Define os dados como variáveis globais para o arquivo utmify.php
                $GLOBALS['utmify_data'] = $utmifyData;
                $_POST['utmify_json'] = $jsonValidation;

                // Verifica se os dados foram definidos corretamente
                error_log("[Webhook] 🔍 Verificação de dados:");
                error_log("[Webhook] 🔍 GLOBALS utmify_data definido: " . (isset($GLOBALS['utmify_data']) ? 'SIM' : 'NÃO'));
                error_log("[Webhook] 🔍 POST utmify_json definido: " . (isset($_POST['utmify_json']) ? 'SIM' : 'NÃO'));
                error_log("[Webhook] 🔍 Primeiros 200 chars do POST: " . substr($_POST['utmify_json'], 0, 200));

                // Captura a saída do arquivo
                ob_start();
                $utmifyPath = __DIR__ . '/utmify.php';

                if (file_exists($utmifyPath)) {
                    error_log("[Webhook] 🔍 Arquivo utmify.php encontrado, executando...");
                    include $utmifyPath;
                    $utmifyResponse = ob_get_contents();
                    $httpCode = 200;
                    $curlError = '';
                    error_log("[Webhook] ✅ utmify.php executado com sucesso");
                } else {
                    $utmifyResponse = 'Arquivo utmify.php não encontrado';
                    $httpCode = 404;
                    $curlError = 'File not found';
                    error_log("[Webhook] ❌ Arquivo utmify.php não encontrado em: " . $utmifyPath);
                }
                ob_end_clean();

                // Decodifica a resposta para análise
                $decodedResponse = json_decode($utmifyResponse, true);
                $responseDecodeError = json_last_error_msg();

                error_log("[Webhook] 🔍 Análise da resposta:");
                error_log("[Webhook] 🔍 Resposta bruta: " . $utmifyResponse);
                error_log("[Webhook] 🔍 Resposta decodificada: " . ($decodedResponse ? print_r($decodedResponse, true) : 'FALHOU'));
                error_log("[Webhook] 🔍 Erro de decodificação: " . $responseDecodeError);

            } catch (Exception $utmifyException) {
                $utmifyResponse = 'Erro ao executar utmify.php: ' . $utmifyException->getMessage();
                $httpCode = 500;
                $curlError = $utmifyException->getMessage();
                error_log("[Webhook] ❌ Erro ao executar utmify.php: " . $utmifyException->getMessage());
                error_log("[Webhook] ❌ Stack trace: " . $utmifyException->getTraceAsString());
            }

            error_log("[Webhook] 📤 Resposta do utmify (HTTP $httpCode): " . $utmifyResponse);
            if ($curlError) {
                error_log("[Webhook] ❌ Erro ao executar utmify: " . $curlError);
            } else {
                error_log("[Webhook] 📊 Resposta decodificada: " . print_r(json_decode($utmifyResponse, true), true));
            }

            custom_log("[Webhook] ✅ Processamento em background concluído");
        } else {
            custom_log("[Webhook] ❌ Não foi possível recuperar os dados do pedido do banco");
        }
    } else {
        custom_log("[Webhook] ℹ️ Status não é APPROVED, pulando processamento em background");
    }

} catch (Exception $e) {
    error_log("[Webhook] ❌ Erro: " . $e->getMessage());
    error_log("[Webhook] 🔍 Stack trace: " . $e->getTraceAsString());
    http_response_code(500);
    echo json_encode(['error' => 'Erro interno do servidor']);
}
?>