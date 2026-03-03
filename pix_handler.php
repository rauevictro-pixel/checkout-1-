<?php
/**
 * Manipulador de Transações PIX - Aureapag
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config.php';

// Classe para manipular transações PIX
class PixHandler {
    private $offerHash;
    private $productHash;
    private $accessToken;
    private $apiUrl;
    private $postbackUrl;

    public function __construct() {
        $config = getSecureConfig();
        $this->offerHash = $config['offerHash'];
        $this->productHash = $config['productHash'];
        $this->accessToken = $config['accessToken'];
        $this->apiUrl = 'https://api.aureapag.com.br/api/public/v1/transactions?api_token=' . $this->accessToken;
        $this->postbackUrl = '/webhook/pix_webhook.php';
    }

    /**
     * Gera dados fictícios para usuário se não fornecidos
     */
    private function generateUserData($data) {
        $defaults = [
            'name' => $this->generateFullName(),
            'email' => '',
            'cpf' => $this->generateCPF(),
            'phone' => $this->generatePhone()
        ];

        // Se nome foi fornecido mas email não, gerar email baseado no nome
        if (!empty($data['name']) && empty($data['email'])) {
            $defaults['email'] = $this->generateEmail($data['name']);
        } elseif (empty($data['email'])) {
            $defaults['email'] = $this->generateEmail($defaults['name']);
        }

        return array_merge($defaults, array_filter($data));
    }

    /**
     * Gera CPF válido
     */
    private function generateCPF() {
        $cpf = '';
        for ($i = 0; $i < 9; $i++) {
            $cpf .= mt_rand(0, 9);
        }
        
        // Primeiro dígito verificador
        $soma = 0;
        for ($i = 0; $i < 9; $i++) {
            $soma += intval($cpf[$i]) * (10 - $i);
        }
        $resto = 11 - ($soma % 11);
        $cpf .= ($resto > 9) ? 0 : $resto;
        
        // Segundo dígito verificador
        $soma = 0;
        for ($i = 0; $i < 10; $i++) {
            $soma += intval($cpf[$i]) * (11 - $i);
        }
        $resto = 11 - ($soma % 11);
        $cpf .= ($resto > 9) ? 0 : $resto;
        
        return $cpf;
    }

    /**
     * Gera nome completo aleatório
     */
    private function generateFullName() {
        $nomes = ['Lucas', 'João', 'Mariana', 'Bruna', 'Carlos', 'Ana', 'Pedro', 'Julia', 'Rafael', 'Camila'];
        $sobrenomes = ['Silva', 'Santos', 'Oliveira', 'Souza', 'Costa', 'Pereira', 'Almeida', 'Ferreira'];
        
        return $nomes[array_rand($nomes)] . ' ' . $sobrenomes[array_rand($sobrenomes)];
    }

    /**
     * Gera telefone aleatório
     */
    private function generatePhone() {
        return '11' . mt_rand(900000000, 999999999);
    }

    /**
     * Gera email baseado no nome
     */
    private function generateEmail($name) {
        $cleanName = strtolower(preg_replace('/[^a-zA-Z]/', '', $name));
        return $cleanName . mt_rand(100, 999) . '@gmail.com';
    }

    /**
     * Constrói payload para API Aureapag
     */
    private function buildPayload($userData, $amount, $utm = []) {
        return [
            "amount" => $amount,
            "offer_hash" => $this->offerHash,
            "payment_method" => "pix",
            "customer" => [
                "name" => $userData['name'],
                "email" => $userData['email'],
                "phone_number" => $userData['phone'],
                "document" => $userData['cpf'],
                "street_name" => "Rua Exemplo",
                "number" => "123",
                "complement" => "Ap 101",
                "neighborhood" => "Centro",
                "city" => "São Paulo",
                "state" => "SP",
                "zip_code" => "01001000"
            ],
            "cart" => [[
                "product_hash" => $this->productHash,
                "title" => "Produto PIX",
                "price" => $amount,
                "quantity" => 1,
                "operation_type" => 1,
                "tangible" => false
            ]],
            "installments" => 1,
            "expire_in_days" => 1,
            "postback_url" => $this->postbackUrl,
            "tracking" => [
                "utm_source" => $utm['utm_source'] ?? '',
                "utm_medium" => $utm['utm_medium'] ?? '',
                "utm_campaign" => $utm['utm_campaign'] ?? '',
                "utm_term" => $utm['utm_term'] ?? '',
                "utm_content" => $utm['utm_content'] ?? ''
            ]
        ];
    }

    /**
     * Executa requisição cURL
     */
    private function executeCurl($url, $payload = null, $method = 'GET') {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json']
        ]);

        if ($method === 'POST' && $payload) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("Erro cURL: $error");
        }

        return ['response' => $response, 'http_code' => $httpCode];
    }

    /**
     * Busca hash da transação
     */
    private function findTransactionHash($transactionId) {
        try {
            $listUrl = 'https://api.aureapag.com.br/api/public/v1/transactions?api_token=' . $this->accessToken;
            $result = $this->executeCurl($listUrl);
            
            if ($result['http_code'] === 200) {
                $transactions = json_decode($result['response'], true);
                if (isset($transactions['data']) && is_array($transactions['data'])) {
                    foreach ($transactions['data'] as $tx) {
                        if (isset($tx['transaction']) && $tx['transaction'] === $transactionId) {
                            return $tx['hash'] ?? null;
                        }
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Erro ao buscar hash da transação: " . $e->getMessage());
        }
        
        return null;
    }

    /**
     * Cria transação PIX
     */
    public function createTransaction($data) {
        try {
            // Validar dados obrigatórios
            $requiredFields = ['amount'];
            foreach ($requiredFields as $field) {
                if (!isset($data[$field]) || empty($data[$field])) {
                    throw new Exception("Campo obrigatório não fornecido: $field");
                }
            }

            $amountReais = floatval($data['amount']);
            $amountCentavos = intval($amountReais * 100);

            // Validar valor mínimo (R$ 5,00 = 500 centavos)
            if ($amountCentavos < 500) {
                throw new Exception("O valor da compra precisa ser no mínimo 5 reais");
            }

            // Gerar dados do usuário
            $userData = $this->generateUserData($data);
            
            // Construir payload
            $payload = $this->buildPayload($userData, $amountCentavos, $data['utm'] ?? []);
            
            // Executar requisição
            $result = $this->executeCurl($this->apiUrl, $payload, 'POST');
            
            if ($result['http_code'] === 200 || $result['http_code'] === 201) {
                $response = json_decode($result['response'], true);
                
                if (!$response) {
                    throw new Exception('Resposta inválida da API');
                }

                $transactionId = $response['transaction'] ?? null;
                $qrCodeText = $response['pix']['pix_qr_code'] ?? '';

                if (!$transactionId || !$qrCodeText) {
                    throw new Exception('Dados da transação incompletos');
                }

                // Buscar hash da transação
                $transactionHash = $this->findTransactionHash($transactionId);

                return [
                    'success' => true,
                    'pix_data' => [
                        'qrCode' => 'https://quickchart.io/qr?text=' . urlencode($qrCodeText),
                        'qrCodeText' => $qrCodeText
                    ],
                    'transaction_id' => $transactionId,
                    'transaction_hash' => $transactionHash,
                    'amount' => $amountReais,
                    'customer_data' => $userData
                ];
            } else {
                $errorData = json_decode($result['response'], true);
                throw new Exception("Erro da API (HTTP {$result['http_code']}): " . ($errorData['message'] ?? 'Erro desconhecido'));
            }

        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'debug' => isset($result) ? $result : null
            ];
        }
    }
}

// Processar requisição
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Método não permitido');
    }

    $input = file_get_contents("php://input");
    $data = json_decode($input, true);

    if (!$data) {
        throw new Exception('Dados JSON inválidos');
    }

    // Criar handler e processar transação
    $pixHandler = new PixHandler();
    $result = $pixHandler->createTransaction($data);

    echo json_encode($result);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
} catch (Error $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Erro interno: ' . $e->getMessage()
    ]);
}
?>
