const axios = require('axios');
const fs = require('fs');
const path = require('path');

// Configurações
const API_URL = 'https://multi.paradisepags.com/api/v1/transaction.php';
const API_KEY = 'sk_ba75eae69ab96fbe4dc07c1863096da6d7e8f76ed88f8bc09b4dc38d3eb34c9a';
const PRODUCT_HASH = 'seu_product_hash_aqui'; // TODO: Substituir pelo hash real

function generateRef() {
    return 'REF-' + Math.random().toString(36).substr(2, 9).toUpperCase();
}

module.exports = async (req, res) => {
    // Habilita CORS
    res.setHeader('Access-Control-Allow-Credentials', true);
    res.setHeader('Access-Control-Allow-Origin', '*');
    res.setHeader('Access-Control-Allow-Methods', 'GET,OPTIONS,PATCH,DELETE,POST,PUT');
    res.setHeader('Access-Control-Allow-Headers', 'X-CSRF-Token, X-Requested-With, Accept, Accept-Version, Content-Length, Content-MD5, Content-Type, Date, X-Api-Version');

    if (req.method === 'OPTIONS') {
        res.status(200).end();
        return;
    }

    if (req.method !== 'POST') {
        return res.status(405).json({ error: 'Method Not Allowed' });
    }

    try {
        // Formdata parsing manual simples ou usar req.body se vier como JSON/BodyParser do Vercel
        // O frontend envia FormData, o Vercel pode não parsear automaticamente sem middleware se for multipart
        // Mas se o frontend enviar JSON é melhor. Vamos assumir que vamos mudar o frontend para enviar JSON.
        // Caso mantenha FormData, teriamos que usar busboy. 
        // VOU ALTERAR O FRONTEND PARA ENVIAR JSON, É MAIS SEGURO EM SERVERLESS.

        const { priceInCents, name, email, document, phone, ...utmParams } = req.body;

        const valor_centavos = parseInt(priceInCents);
        if (!valor_centavos || valor_centavos < 500) {
            throw new Error('Valor inválido (mínimo 500 centavos)');
        }

        const payload = {
            amount: valor_centavos,
            description: `Upgrade - ${name}`,
            reference: generateRef(),
            postback_url: `https://${req.headers.host}/api/webhook`,
            productHash: PRODUCT_HASH,
            customer: {
                name: name,
                email: email,
                document: document.replace(/\D/g, ''),
                phone: phone.replace(/\D/g, '')
            },
            tracking: utmParams
        };

        console.log('[Paradise] Sending payload:', JSON.stringify(payload));

        const response = await axios.post(API_URL, payload, {
            headers: {
                'X-API-Key': API_KEY,
                'Content-Type': 'application/json'
            }
        });

        const result = response.data;
        console.log('[Paradise] Response:', JSON.stringify(result));

        if (!result.transaction_id) {
            throw new Error('transaction_id não retornado pela API');
        }

        // Extrai QR Code
        const pixCode = result.qr_code;
        let qrCodeUrl = result.qr_code_base64;

        if (!qrCodeUrl && pixCode) {
            qrCodeUrl = `https://api.qrserver.com/v1/create-qr-code/?data=${encodeURIComponent(pixCode)}&size=300x300&charset-source=UTF-8&charset-target=UTF-8&qzone=1&format=png&ecc=L`;
        }

        res.status(200).json({
            success: true,
            token: result.transaction_id,
            pixCode: pixCode,
            qrCodeUrl: qrCodeUrl,
            valor: valor_centavos / 100,
            payment_status: 'pending'
        });

    } catch (error) {
        console.error('[Paradise] Error:', error.message);
        if (error.response) {
            console.error('[Paradise] API Error Data:', error.response.data);
        }
        res.status(500).json({
            success: false,
            message: 'Erro ao gerar o PIX: ' + error.message
        });
    }
};
