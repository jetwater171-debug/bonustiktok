// Webhook handler
// Note: Since we don't have a database in Serverless (stateless), we just log the webhook
// and optionally forward to tracking services like Utmify if we had the logic.
// The user's original PHP code included a 'utmify.php' file which is missing.
// So we will just acknowledge the webhook for now to prevent retries.

module.exports = async (req, res) => {
    if (req.method !== 'POST') {
        return res.status(405).send('Method Not Allowed');
    }

    console.log('[Webhook] Received:', JSON.stringify(req.body));

    // TODO: Implement Utmify integration here if credentials/logic provided.
    // Currently, we just return 200 OK to Paradise API.

    res.status(200).json({ success: true });
};
