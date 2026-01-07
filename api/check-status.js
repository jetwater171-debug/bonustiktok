const axios = require('axios');

const API_KEY = 'sk_ba75eae69ab96fbe4dc07c1863096da6d7e8f76ed88f8bc09b4dc38d3eb34c9a';

module.exports = async (req, res) => {
    // CORS
    res.setHeader('Access-Control-Allow-Credentials', true);
    res.setHeader('Access-Control-Allow-Origin', '*');
    res.setHeader('Access-Control-Allow-Methods', 'GET,OPTIONS');
    res.setHeader('Access-Control-Allow-Headers', 'Content-Type');

    if (req.method === 'OPTIONS') return res.status(200).end();

    const { id } = req.query;

    if (!id) {
        return res.status(400).json({ error: 'ID is required' });
    }

    try {
        const apiUrl = `https://multi.paradisepags.com/api/v1/query.php?action=get_transaction&id=${encodeURIComponent(id)}`;

        const response = await axios.get(apiUrl, {
            headers: {
                'X-API-Key': API_KEY,
                'Content-Type': 'application/json'
            }
        });

        const data = response.data;

        // Mapeia resposta para compatibilidade com frontend
        if (data && data.status) {
            // Estrutura bizarra legada que o frontend espera: result.data.mangofy_data.data.payment_status
            res.status(200).json({
                success: true,
                status: data.status,
                data: {
                    payment_status: data.status,
                    mangofy_data: {
                        data: {
                            payment_status: data.status,
                            payment_code: data.id
                        }
                    }
                }
            });
        } else {
            res.status(404).json({ success: false, status: 'not_found' });
        }

    } catch (error) {
        console.error('Check Status Error:', error.message);
        res.status(500).json({ success: false, message: 'Internal Server Error' });
    }
};
