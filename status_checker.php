<?php
/**
 * Verificador de Status de Pagamento - Versão Refatorada
 * Substitui o verificar_status.php com melhor estrutura e segurança
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config.php';

// Classe para verificar status de pagamentos
class StatusChecker {
    private $accessToken;
    private $baseUrl;

    public function __construct() {
        $config = getSecureConfig();
        $this->accessToken = $config['accessToken'];
        $this->baseUrl = 'https://api.aureapag.com.br/api/public/v1/transactions/';
    }

    /**
     * Executa requisição cURL
     */
    private function executeCurl($url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true
        ]);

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
     * Verifica status da transação
     */
    public function checkStatus($hash) {
        try {
            if (empty($hash)) {
                throw new Exception('Hash da transação não fornecido');
            }

            // Sanitizar hash
            $hash = preg_replace('/[^a-zA-Z0-9]/', '', $hash);
            if (strlen($hash) < 10) {
                throw new Exception('Hash da transação inválido');
            }

            // Construir URL
            $url = $this->baseUrl . urlencode($hash) . '?api_token=' . $this->accessToken;
            
            // Executar requisição
            $result = $this->executeCurl($url);

            if ($result['http_code'] === 200) {
                $data = json_decode($result['response'], true);
                
                if (!$data) {
                    throw new Exception('Resposta inválida da API');
                }

                // Processar resposta para formato padronizado
                return $this->processResponse($data);
                
            } elseif ($result['http_code'] === 404) {
                return [
                    'success' => false,
                    'error' => 'Transação não encontrada',
                    'payment_status' => 'not_found'
                ];
            } else {
                throw new Exception("Erro da API (HTTP {$result['http_code']})");
            }

        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'payment_status' => 'error'
            ];
        }
    }

    /**
     * Processa resposta da API para formato padronizado
     */
    private function processResponse($data) {
        // Mapear status da API para status padronizado
        $statusMap = [
            'paid' => 'paid',
            'pending' => 'pending',
            'cancelled' => 'cancelled',
            'expired' => 'expired',
            'refunded' => 'refunded'
        ];

        $apiStatus = $data['payment_status'] ?? 'unknown';
        $standardStatus = $statusMap[$apiStatus] ?? 'unknown';

        $response = [
            'success' => true,
            'payment_status' => $standardStatus,
            'transaction_id' => $data['transaction'] ?? null,
            'hash' => $data['hash'] ?? null,
            'amount' => $data['amount'] ?? null,
            'created_at' => $data['created_at'] ?? null,
            'updated_at' => $data['updated_at'] ?? null
        ];

        // Adicionar dados específicos se pagamento foi aprovado
        if ($standardStatus === 'paid') {
            $response['paid_at'] = $data['paid_at'] ?? $data['updated_at'];
            $response['payment_method'] = $data['payment_method'] ?? 'pix';
        }

        // Adicionar dados do cliente se disponíveis
        if (isset($data['customer'])) {
            $response['customer'] = [
                'name' => $data['customer']['name'] ?? null,
                'email' => $data['customer']['email'] ?? null,
                'document' => $data['customer']['document'] ?? null
            ];
        }

        // Retornar resposta original também para compatibilidade
        $response['raw_response'] = $data;

        return $response;
    }

    /**
     * Verifica múltiplas transações
     */
    public function checkMultipleStatus($hashes) {
        $results = [];
        
        foreach ($hashes as $hash) {
            $results[$hash] = $this->checkStatus($hash);
        }
        
        return $results;
    }
}

// Processar requisição
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        throw new Exception('Método não permitido');
    }

    // Obter parâmetros
    $hash = $_GET['transaction_hash'] ?? $_GET['hash'] ?? null;
    $hashes = $_GET['hashes'] ?? null; // Para verificação múltipla

    // Validar se pelo menos um hash foi fornecido
    if (empty($hash) && empty($hashes)) {
        throw new Exception('Hash da transação não fornecido');
    }

    // Criar verificador
    $statusChecker = new StatusChecker();

    // Verificar múltiplos hashes se fornecidos
    if (!empty($hashes)) {
        $hashArray = explode(',', $hashes);
        $hashArray = array_map('trim', $hashArray);
        $result = $statusChecker->checkMultipleStatus($hashArray);
    } else {
        // Verificar hash único
        $result = $statusChecker->checkStatus($hash);
    }

    echo json_encode($result);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'payment_status' => 'error'
    ]);
} catch (Error $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Erro interno: ' . $e->getMessage(),
        'payment_status' => 'error'
    ]);
}
?>
