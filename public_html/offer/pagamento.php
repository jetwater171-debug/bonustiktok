<?php
// Habilita o log de erros
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

// Função para salvar log em arquivo
function logToFile($message, $data = null)
{
    $logFile = __DIR__ . '/mangofy_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] $message";
    if ($data !== null) {
        $logMessage .= "\n" . (is_array($data) || is_object($data) ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : $data);
    }
    $logMessage .= "\n" . str_repeat('-', 80) . "\n";
    file_put_contents($logFile, $logMessage, FILE_APPEND);
}

// Função para gerar CPF válido
function gerarCPF()
{
    $cpf = '';
    for ($i = 0; $i < 9; $i++) {
        $cpf .= rand(0, 9);
    }

    $soma = 0;
    for ($i = 0; $i < 9; $i++) {
        $soma += intval($cpf[$i]) * (10 - $i);
    }
    $resto = $soma % 11;
    $digito1 = ($resto < 2) ? 0 : 11 - $resto;
    $cpf .= $digito1;

    $soma = 0;
    for ($i = 0; $i < 10; $i++) {
        $soma += intval($cpf[$i]) * (11 - $i);
    }
    $resto = $soma % 11;
    $digito2 = ($resto < 2) ? 0 : 11 - $resto;
    $cpf .= $digito2;

    $invalidos = [
        '00000000000',
        '11111111111',
        '22222222222',
        '33333333333',
        '44444444444',
        '55555555555',
        '66666666666',
        '77777777777',
        '88888888888',
        '99999999999'
    ];

    if (in_array($cpf, $invalidos)) {
        return gerarCPF();
    }

    return $cpf;
}

try {
    // Configurações da API Paradise
    $apiUrl = 'https://multi.paradisepags.com/api/v1/transaction.php';
    $apiKey = 'sk_ba75eae69ab96fbe4dc07c1863096da6d7e8f76ed88f8bc09b4dc38d3eb34c9a';
    $productHash = 'seu_product_hash_aqui'; // TODO: Substitua pelo Hash do Produto da Paradise


    // Conecta ao SQLite (arquivo de banco de dados)
    $dbPath = __DIR__ . '/database.sqlite';
    $db = new PDO("sqlite:$dbPath");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Verifica se a tabela 'pedidos' existe e cria se necessário
    $db->exec("CREATE TABLE IF NOT EXISTS pedidos (
        transaction_id TEXT PRIMARY KEY,
        status TEXT NOT NULL,
        valor INTEGER NOT NULL,
        nome TEXT,
        email TEXT,
        cpf TEXT,
        utm_params TEXT,
        utm_data TEXT,
        created_at TEXT,
        updated_at TEXT
    )");

    // Recebe os parâmetros
    $nome = isset($_POST['nome']) ? trim($_POST['nome']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';

    $valor = isset($_POST['priceInCents']) ? floatval($_POST['priceInCents']) : 0.00;
    $valor_centavos = intval($valor);

    if (!$valor || $valor < 500) {
        throw new Exception('Valor inválido (mínimo 500 centavos)');
    }

    // Gera dados do cliente
    $nomes_masculinos = [
        'João',
        'Pedro',
        'Lucas',
        'Miguel',
        'Arthur',
        'Gabriel',
        'Bernardo',
        'Rafael',
        'Gustavo',
        'Felipe',
        'Daniel',
        'Matheus',
        'Bruno',
        'Thiago',
        'Carlos'
    ];

    $nomes_femininos = [
        'Maria',
        'Ana',
        'Julia',
        'Sofia',
        'Isabella',
        'Helena',
        'Valentina',
        'Laura',
        'Alice',
        'Manuela',
        'Beatriz',
        'Clara',
        'Luiza',
        'Mariana',
        'Sophia'
    ];

    $sobrenomes = [
        'Silva',
        'Santos',
        'Oliveira',
        'Souza',
        'Rodrigues',
        'Ferreira',
        'Alves',
        'Pereira',
        'Lima',
        'Gomes',
        'Costa',
        'Ribeiro',
        'Martins',
        'Carvalho',
        'Almeida',
        'Lopes',
        'Soares',
        'Fernandes',
        'Vieira',
        'Barbosa'
    ];

    // Parâmetros UTM
    $utmParams = [
        'utm_source' => $_POST['utm_source'] ?? null,
        'utm_medium' => $_POST['utm_medium'] ?? null,
        'utm_campaign' => $_POST['utm_campaign'] ?? null,
        'utm_content' => $_POST['utm_content'] ?? null,
        'utm_term' => $_POST['utm_term'] ?? null,
        'xcod' => $_POST['xcod'] ?? null,
        'sck' => $_POST['sck'] ?? null
    ];

    $utmParams = array_filter($utmParams, function ($value) {
        return $value !== null && $value !== '';
    });

    error_log("[Pagamento] 📊 Parâmetros UTM recebidos: " . json_encode($utmParams));

    // Gera dados do cliente
    $genero = rand(0, 1);

    $nome_cliente = isset($_POST['nome']) && !empty(trim($_POST['nome'])) ? trim($_POST['nome']) :
        ($genero ? $nomes_masculinos[array_rand($nomes_masculinos)] : $nomes_femininos[array_rand($nomes_femininos)]) . ' ' .
        $sobrenomes[array_rand($sobrenomes)];

    $email = isset($_POST['email']) && !empty(trim($_POST['email'])) ? trim($_POST['email']) :
        strtolower(preg_replace('/[^a-z0-9]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $nome_cliente))) . rand(100, 999) . '@email.com';

    $cpf = isset($_POST['cpf']) && !empty(trim($_POST['cpf'])) ? preg_replace('/[^0-9]/', '', trim($_POST['cpf'])) : gerarCPF();
    $phone = isset($_POST['phone']) ? preg_replace('/[^0-9]/', '', trim($_POST['phone'])) : '11999999999';

    error_log("[Mangofy] 📝 Preparando dados para envio: " . json_encode([
        'valor' => $valor,
        'valor_centavos' => $valor_centavos,
        'nome' => $nome_cliente,
        'email' => $email,
        'cpf' => $cpf
    ]));

    // Monta payload para Paradise
    $reference = uniqid('REF-');

    $data = [
        "amount" => $valor_centavos,
        "description" => "Upgrade -" . $nome_cliente,
        "reference" => $reference,
        "postback_url" => "https://" . $_SERVER['HTTP_HOST'] . "/webhook.php",
        "productHash" => $productHash,
        "customer" => [
            "name" => $nome_cliente,
            "email" => $email,
            "document" => $cpf,
            "phone" => $phone
        ],
        "tracking" => $utmParams
    ];

    error_log("[Paradise] 🌐 URL da requisição: " . $apiUrl);
    error_log("[Paradise] 📦 Dados enviados: " . json_encode($data));

    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-API-Key: ' . $apiKey,
        'Content-Type: application/json'
    ]);

    curl_setopt($ch, CURLOPT_VERBOSE, true);
    $verbose = fopen('php://temp', 'w+');
    curl_setopt($ch, CURLOPT_STDERR, $verbose);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    $curlErrno = curl_errno($ch);

    rewind($verbose);
    $verboseLog = stream_get_contents($verbose);

    // Log em arquivo
    logToFile("📦 PAYLOAD ENVIADO PARA PARADISE", $data);
    logToFile("📊 HTTP Status Code: $httpCode");
    logToFile("📄 RESPOSTA BRUTA DA PARADISE", $response);

    if ($curlError) {
        logToFile("❌ Erro cURL: $curlError (errno: $curlErrno)");
        throw new Exception("Erro na requisição: " . $curlError);
    }

    curl_close($ch);

    if ($httpCode !== 200) {
        throw new Exception("Erro na API: HTTP " . $httpCode . " - " . $response);
    }

    $result = json_decode($response, true);

    // Log da resposta decodificada
    logToFile("🔍 RESPOSTA DECODIFICADA (JSON -> ARRAY)", $result);

    if (json_last_error() !== JSON_ERROR_NONE) {
        logToFile("❌ Erro ao decodificar JSON: " . json_last_error_msg());
        throw new Exception("Erro ao decodificar resposta: " . json_last_error_msg() . " - Resposta: " . $response);
    }

    if (!isset($result['transaction_id'])) {
        logToFile("❌ transaction_id não encontrado. Chaves disponíveis: " . implode(', ', array_keys($result ?? [])));
        throw new Exception("transaction_id não encontrado na resposta da API");
    }

    session_start();
    $_SESSION['payment_id'] = $result['transaction_id'];

    error_log("[Paradise] 💳 Transação criada com sucesso: " . $result['transaction_id']);
    error_log("[Paradise] 📄 Resposta completa da API: " . $response);

    // Dados para utmify
    $utmifyData = [
        'orderId' => $result['transaction_id'],
        'platform' => 'Paradise',
        'paymentMethod' => 'pix',
        'status' => $result['status'] == 'success' ? 'pending' : $result['status'], // Paradise retorna success na criação, mas status real é pending geralmente
        'createdAt' => date('Y-m-d H:i:s'),
        'approvedDate' => null,
        'refundedAt' => null,
        'customer' => [
            'name' => $nome_cliente,
            'email' => $email,
            'phone' => $phone,
            'document' => $cpf,
            'country' => 'BR',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null
        ],
        'products' => [
            [
                'id' => 'DELIVERY001',
                'name' => 'Delivery',
                'planId' => null,
                'planName' => null,
                'quantity' => 1,
                'priceInCents' => $valor_centavos
            ]
        ],
        'trackingParameters' => $utmParams,
        'commission' => [
            'totalPriceInCents' => $valor_centavos,
            'gatewayFeeInCents' => 0,
            'userCommissionInCents' => $valor_centavos
        ],
        'isTest' => false
    ];

    error_log("[Utmify] 📦 Preparando dados para envio ao utmify-pendente.php: " . json_encode($utmifyData));

    // Chama utmify-pendente.php
    try {
        $jsonValidation = json_encode($utmifyData);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("[Sistema] ❌ Erro ao codificar JSON para utmify: " . json_last_error_msg());
            throw new Exception("Erro na codificação JSON: " . json_last_error_msg());
        }

        $GLOBALS['utmify_data'] = $utmifyData;
        $_POST['utmify_json'] = $jsonValidation;

        ob_start();
        $utmifyPath = __DIR__ . '/utmify-pendente.php';

        if (file_exists($utmifyPath)) {
            include $utmifyPath;
            $utmifyResponse = ob_get_contents();
            $utmifyHttpCode = 200;
        } else {
            $utmifyResponse = 'Arquivo utmify-pendente.php não encontrado';
            $utmifyHttpCode = 404;
        }
        ob_end_clean();

    } catch (Exception $utmifyException) {
        $utmifyResponse = 'Erro ao executar utmify-pendente.php: ' . $utmifyException->getMessage();
        $utmifyHttpCode = 500;
        error_log("[Sistema] ❌ Erro utmify: " . $utmifyException->getMessage());
    }

    // Salva os dados no SQLite
    $stmt = $db->prepare("INSERT INTO pedidos (transaction_id, status, valor, nome, email, cpf, utm_params, created_at, utm_data) 
        VALUES (:transaction_id, :status, :valor, :nome, :email, :cpf, :utm_params, :created_at, :utm_data)");
    $stmt->execute([
        'transaction_id' => $result['transaction_id'],
        'status' => 'pending', // Assume pending na criação
        'valor' => $valor_centavos,
        'nome' => $nome_cliente,
        'email' => $email,
        'cpf' => $cpf,
        'utm_params' => json_encode($utmParams),
        'utm_data' => json_encode($utmifyData),
        'created_at' => date('c')
    ]);

    // Log completo da resposta para debug
    error_log("[Paradise] 🔍 Estrutura completa da resposta: " . print_r($result, true));

    // Preparar resposta - extrai dados do PIX da resposta da Paradise
    $pixCode = $result['qr_code'] ?? null;
    $qrCodeImage = $result['qr_code_base64'] ?? null;

    // Se não vier base64, tenta gerar (fallback)
    if (!$qrCodeImage && $pixCode) {
        $qrCodeImage = 'https://api.qrserver.com/v1/create-qr-code/?data=' . urlencode($pixCode) . '&size=300x300&charset-source=UTF-8&charset-target=UTF-8&qzone=1&format=png&ecc=L';
    }

    logToFile("✅ PIX Code extraído: " . ($pixCode ?? 'NULL'));
    // logToFile("✅ QR Code Base64/URL: " . ($qrCodeImage ? 'SIM' : 'NÃO')); // Base64 muito grande para logar

    $responseData = [
        'success' => true,
        'token' => $result['transaction_id'],
        'pixCode' => $pixCode,
        'qrCodeUrl' => $qrCodeImage,
        'valor' => $valor,
        'payment_status' => 'pending',
        'logs' => [
            'utmParams' => $utmParams,
            'transacao' => [
                'valor' => $valor,
                'cliente' => $nome_cliente,
                'email' => $email
            ]
        ]
    ];

    error_log("[Paradise] 📤 Enviando resposta ao frontend: " . json_encode($responseData));
    echo json_encode($responseData);

} catch (Exception $e) {
    error_log("[Paradise] ❌ Erro: " . $e->getMessage());
    error_log("[Mangofy] 🔍 Stack trace: " . $e->getTraceAsString());

    echo json_encode([
        'success' => false,
        'message' => 'Erro ao gerar o PIX: ' . $e->getMessage()
    ]);
}
?>