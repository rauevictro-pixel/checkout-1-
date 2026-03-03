<?php
/**
 * Configuração do Checkout - GoatPay
 * Gerado automaticamente
 */

// Verificar se foi chamado diretamente
if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    http_response_code(403);
    die('Acesso negado');
}

// Credenciais GoatPay
$CHECKOUT_CONFIG = [
    'pageUid' => 'pg_69a6fafa561a6',
    'offerHash' => 'dmhyx1r95u',
    'productHash' => 'ii4zychcd3',
    'accessToken' => 'SGDzmvzze6LoCdRwRP4mTJbl8JQZOuFJJkTS9qoFld5pruY7C5ZHMx74Yl3u',
    'redirectUrl' => 'https://google.com',
    'upsellUrl' => '',
    'productPrice' => 6490,
    'productName' => 'Kit Casal Modelo Novo Relâmpago Mcqueen',
    'productDescription' => 'Proteção UV400 completa para seus olhos',
    'fieldName' => true,
    'fieldWhatsapp' => true,
    'fieldEmail' => true,
    'fieldCpf' => true
];

function getCheckoutConfig() {
    global $CHECKOUT_CONFIG;
    return [
        'pageUid' => $CHECKOUT_CONFIG['pageUid'],
        'redirectUrl' => $CHECKOUT_CONFIG['redirectUrl'],
        'upsellUrl' => $CHECKOUT_CONFIG['upsellUrl'],
        'productPrice' => $CHECKOUT_CONFIG['productPrice'],
        'productName' => $CHECKOUT_CONFIG['productName'],
        'productDescription' => $CHECKOUT_CONFIG['productDescription'],
        'fieldName' => $CHECKOUT_CONFIG['fieldName'],
        'fieldWhatsapp' => $CHECKOUT_CONFIG['fieldWhatsapp'],
        'fieldEmail' => $CHECKOUT_CONFIG['fieldEmail'],
        'fieldCpf' => $CHECKOUT_CONFIG['fieldCpf']
    ];
}

function getSecureConfig() {
    global $CHECKOUT_CONFIG;
    return $CHECKOUT_CONFIG;
}
?>