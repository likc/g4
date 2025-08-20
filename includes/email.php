<?php
// includes/email.php
// Sistema de email integrado com Mailgun para Gourmeria

require_once dirname(__DIR__) . '/config/database.php';

class EmailSystem {
    private $db;
    private $mailgunDomain;
    private $mailgunApiKey;
    private $fromEmail;
    private $fromName;
    
    public function __construct() {
        $this->db = getDB();
        $this->loadSettings();
    }
    
    private function loadSettings() {
        $settings = $this->db->fetchAll("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('mailgun_domain', 'mailgun_api_key', 'contact_email', 'site_name')");
        
        foreach ($settings as $setting) {
            switch ($setting['setting_key']) {
                case 'mailgun_domain':
                    $this->mailgunDomain = $setting['setting_value'];
                    break;
                case 'mailgun_api_key':
                    $this->mailgunApiKey = $setting['setting_value'];
                    break;
                case 'contact_email':
                    $this->fromEmail = $setting['setting_value'] ?: 'noreply@gourmeria.jp';
                    break;
                case 'site_name':
                    $this->fromName = $setting['setting_value'] ?: 'Gourmeria.jp';
                    break;
            }
        }
    }
    
    public function sendEmail($to, $subject, $htmlBody, $textBody = null, $template = null) {
        if (!$this->mailgunDomain || !$this->mailgunApiKey) {
            error_log("Mailgun not configured");
            return false;
        }
        
        $url = "https://api.mailgun.net/v3/{$this->mailgunDomain}/messages";
        
        $postData = [
            'from' => "{$this->fromName} <{$this->fromEmail}>",
            'to' => $to,
            'subject' => $subject,
            'html' => $htmlBody
        ];
        
        if ($textBody) {
            $postData['text'] = $textBody;
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_USERPWD, "api:{$this->mailgunApiKey}");
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        // Log do email
        $this->logEmail($to, $subject, $template, $httpCode === 200 ? 'sent' : 'failed', $error);
        
        return $httpCode === 200;
    }
    
    private function logEmail($recipientEmail, $subject, $template, $status, $error = null) {
        try {
            $this->db->insert('email_logs', [
                'recipient_email' => $recipientEmail,
                'subject' => $subject,
                'template' => $template,
                'status' => $status,
                'error_message' => $error,
                'sent_at' => date('Y-m-d H:i:s')
            ]);
        } catch (Exception $e) {
            // Se falhar, não queremos quebrar o fluxo
            error_log("Failed to log email: " . $e->getMessage());
        }
    }
    
    public function sendOrderConfirmation($orderNumber, $customerEmail) {
        $order = $this->db->fetch(
            "SELECT o.*, u.name as customer_name 
             FROM orders o 
             JOIN users u ON o.user_id = u.id 
             WHERE o.order_number = ?",
            [$orderNumber]
        );
        
        if (!$order) {
            return false;
        }
        
        $orderItems = $this->db->fetchAll(
            "SELECT * FROM order_items WHERE order_id = ?",
            [$order['id']]
        );
        
        $subject = "Confirmação do Pedido #{$orderNumber} - Gourmeria.jp";
        
        $htmlBody = $this->getOrderConfirmationTemplate($order, $orderItems);
        
        return $this->sendEmail($customerEmail, $subject, $htmlBody, null, 'order_confirmation');
    }
    
    public function sendOrderStatusUpdate($orderNumber, $newStatus, $trackingNumber = null) {
        $order = $this->db->fetch(
            "SELECT o.*, u.name as customer_name, u.email as customer_email 
             FROM orders o 
             JOIN users u ON o.user_id = u.id 
             WHERE o.order_number = ?",
            [$orderNumber]
        );
        
        if (!$order) {
            return false;
        }
        
        $statusMessages = [
            'processing' => 'Seu pedido está sendo preparado',
            'paid' => 'Pagamento confirmado',
            'shipped' => 'Seu pedido foi enviado',
            'delivered' => 'Seu pedido foi entregue',
            'cancelled' => 'Seu pedido foi cancelado'
        ];
        
        $subject = "Atualização do Pedido #{$orderNumber} - " . ($statusMessages[$newStatus] ?? 'Status atualizado');
        
        $htmlBody = $this->getOrderStatusTemplate($order, $newStatus, $trackingNumber);
        
        return $this->sendEmail($order['customer_email'], $subject, $htmlBody, null, 'order_status');
    }
    
    public function sendNewsletter($subject, $content, $recipientList = null) {
        if ($recipientList === null) {
            $recipients = $this->db->fetchAll(
                "SELECT email, name FROM newsletter_subscribers WHERE status = 'active'"
            );
        } else {
            $recipients = $recipientList;
        }
        
        $successCount = 0;
        $failureCount = 0;
        
        foreach ($recipients as $recipient) {
            $personalizedContent = str_replace(
                ['{{name}}', '{{email}}'],
                [$recipient['name'] ?? 'Cliente', $recipient['email']],
                $content
            );
            
            $htmlBody = $this->getNewsletterTemplate($personalizedContent, $recipient['email']);
            
            if ($this->sendEmail($recipient['email'], $subject, $htmlBody, null, 'newsletter')) {
                $successCount++;
            } else {
                $failureCount++;
            }
        }
        
        return [
            'success' => $successCount,
            'failed' => $failureCount
        ];
    }
    
    public function subscribeNewsletter($email, $name = null) {
        // Verificar se já está inscrito
        $existing = $this->db->fetch(
            "SELECT status FROM newsletter_subscribers WHERE email = ?",
            [$email]
        );
        
        if ($existing) {
            if ($existing['status'] === 'active') {
                return ['success' => false, 'message' => 'Este email já está inscrito na newsletter.'];
            } else {
                // Reativar inscrição
                $this->db->update(
                    'newsletter_subscribers',
                    ['status' => 'active', 'name' => $name],
                    'email = ?',
                    [$email]
                );
                return ['success' => true, 'message' => 'Inscrição reativada com sucesso!'];
            }
        }
        
        // Nova inscrição
        $this->db->insert('newsletter_subscribers', [
            'email' => $email,
            'name' => $name,
            'status' => 'active',
            'subscribed_at' => date('Y-m-d H:i:s')
        ]);
        
        // Enviar email de boas-vindas
        $this->sendWelcomeEmail($email, $name);
        
        return ['success' => true, 'message' => 'Inscrição realizada com sucesso!'];
    }
    
    public function unsubscribeNewsletter($email) {
        $this->db->update(
            'newsletter_subscribers',
            ['status' => 'unsubscribed'],
            'email = ?',
            [$email]
        );
        
        return ['success' => true, 'message' => 'Você foi removido da newsletter.'];
    }
    
    private function sendWelcomeEmail($email, $name) {
        $subject = "Bem-vindo à Gourmeria.jp!";
        $htmlBody = $this->getWelcomeTemplate($name);
        
        return $this->sendEmail($email, $subject, $htmlBody, null, 'welcome');
    }
    
    private function getOrderConfirmationTemplate($order, $orderItems) {
        $shippingAddress = json_decode($order['shipping_address'], true);
        
        $itemsHtml = '';
        foreach ($orderItems as $item) {
            $itemsHtml .= "
                <tr>
                    <td style='padding: 10px; border-bottom: 1px solid #eee;'>
                        {$item['product_name']}<br>
                        <small>Quantidade: {$item['quantity']} × ¥" . number_format($item['price'], 0) . "</small>
                    </td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right;'>
                        ¥" . number_format($item['total'], 0) . "
                    </td>
                </tr>
            ";
        }
        
        $trackingInfo = '';
        if ($order['tracking_number']) {
            $trackingInfo = "
                <p style='background: #f8f9fa; padding: 15px; border-radius: 8px; margin: 20px 0;'>
                    <strong>Código de Rastreamento:</strong> {$order['tracking_number']}<br>
                    <a href='https://track.kuronekoyamato.co.jp/?number=" . urlencode($order['tracking_number']) . "' target='_blank'>Rastrear Pedido</a>
                </p>
            ";
        }
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Confirmação do Pedido</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='text-align: center; margin-bottom: 30px;'>
                <h1 style='color: #d4af37; margin-bottom: 10px;'>Gourmeria.jp</h1>
                <h2 style='color: #2c1810;'>Pedido Confirmado!</h2>
            </div>
            
            <div style='background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 20px;'>
                <h3 style='margin-top: 0; color: #2c1810;'>Detalhes do Pedido</h3>
                <p><strong>Número do Pedido:</strong> #{$order['order_number']}</p>
                <p><strong>Data:</strong> " . date('d/m/Y H:i', strtotime($order['created_at'])) . "</p>
                <p><strong>Status:</strong> " . ucfirst($order['status']) . "</p>
            </div>
            
            <h3 style='color: #2c1810;'>Itens do Pedido</h3>
            <table style='width: 100%; border-collapse: collapse; margin-bottom: 20px;'>
                {$itemsHtml}
                <tr style='background: #f8f9fa;'>
                    <td style='padding: 15px; font-weight: bold;'>Total</td>
                    <td style='padding: 15px; text-align: right; font-weight: bold; color: #d4af37;'>
                        ¥" . number_format($order['total_amount'], 0) . "
                    </td>
                </tr>
            </table>
            
            {$trackingInfo}
            
            <div style='background: #e3f2fd; padding: 20px; border-radius: 10px; margin: 20px 0;'>
                <h3 style='margin-top: 0; color: #1976d2;'>Informações Importantes</h3>
                <p>• Você receberá atualizações sobre o status do seu pedido</p>
                <p>• Para dúvidas, entre em contato: contato@gourmeria.jp</p>
                <p>• Obrigado por escolher a Gourmeria.jp!</p>
            </div>
            
            <div style='text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; color: #666; font-size: 14px;'>
                <p>Gourmeria.jp - Chocolates Artesanais do Japão</p>
                <p>Para cancelar o recebimento destes emails, <a href='https://gourmeria.jp/unsubscribe?email=" . urlencode($order['customer_email']) . "'>clique aqui</a></p>
            </div>
        </body>
        </html>
        ";
    }
    
    private function getOrderStatusTemplate($order, $status, $trackingNumber) {
        $statusMessages = [
            'processing' => ['title' => 'Preparando seu Pedido', 'message' => 'Estamos preparando seus chocolates com muito carinho!'],
            'paid' => ['title' => 'Pagamento Confirmado', 'message' => 'Seu pagamento foi confirmado. Em breve iniciaremos a preparação.'],
            'shipped' => ['title' => 'Pedido Enviado', 'message' => 'Seu pedido está a caminho! Use o código de rastreamento para acompanhar.'],
            'delivered' => ['title' => 'Pedido Entregue', 'message' => 'Seu pedido foi entregue! Esperamos que aproveite nossos chocolates.'],
            'cancelled' => ['title' => 'Pedido Cancelado', 'message' => 'Seu pedido foi cancelado. Entre em contato se tiver dúvidas.']
        ];
        
        $statusInfo = $statusMessages[$status] ?? ['title' => 'Status Atualizado', 'message' => 'O status do seu pedido foi atualizado.'];
        
        $trackingHtml = '';
        if ($trackingNumber && $status === 'shipped') {
            $trackingHtml = "
                <div style='background: #e8f5e8; padding: 20px; border-radius: 10px; margin: 20px 0;'>
                    <h3 style='color: #2e7d32; margin-top: 0;'>Código de Rastreamento</h3>
                    <p><strong>{$trackingNumber}</strong></p>
                    <p><a href='https://track.kuronekoyamato.co.jp/?number=" . urlencode($trackingNumber) . "' target='_blank' style='color: #2e7d32;'>Rastrear no site do Yamato</a></p>
                </div>
            ";
        }
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Atualização do Pedido</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='text-align: center; margin-bottom: 30px;'>
                <h1 style='color: #d4af37; margin-bottom: 10px;'>Gourmeria.jp</h1>
                <h2 style='color: #2c1810;'>{$statusInfo['title']}</h2>
            </div>
            
            <div style='background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 20px;'>
                <p><strong>Pedido:</strong> #{$order['order_number']}</p>
                <p><strong>Status:</strong> " . ucfirst($status) . "</p>
            </div>
            
            {$trackingHtml}
            
            <div style='text-align: center; margin-top: 30px;'>
                <a href='https://gourmeria.jp/account/orders.php' 
                   style='background: #d4af37; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; display: inline-block;'>
                    Ver Detalhes do Pedido
                </a>
            </div>
            
            <div style='text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; color: #666; font-size: 14px;'>
                <p>Gourmeria.jp - Chocolates Artesanais do Japão</p>
            </div>
        </body>
        </html>
        ";
    }
    
    private function getNewsletterTemplate($content, $recipientEmail) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Newsletter Gourmeria.jp</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='text-align: center; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 2px solid #d4af37;'>
                <h1 style='color: #d4af37; margin-bottom: 10px;'>Gourmeria.jp</h1>
                <p style='color: #666;'>Chocolates Artesanais do Japão</p>
            </div>
            
            <div style='margin-bottom: 30px;'>
                {$content}
            </div>
            
            <div style='background: #f8f9fa; padding: 20px; border-radius: 10px; text-align: center;'>
                <h3 style='color: #2c1810; margin-bottom: 15px;'>Visite nossa loja</h3>
                <a href='https://gourmeria.jp' 
                   style='background: #d4af37; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; display: inline-block;'>
                    Explorar Produtos
                </a>
            </div>
            
            <div style='text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; color: #666; font-size: 14px;'>
                <p>Gourmeria.jp - Chocolates Artesanais do Japão</p>
                <p>Para cancelar o recebimento, <a href='https://gourmeria.jp/unsubscribe?email=" . urlencode($recipientEmail) . "'>clique aqui</a></p>
            </div>
        </body>
        </html>
        ";
    }
    
    private function getWelcomeTemplate($name) {
        $greeting = $name ? "Olá, {$name}!" : "Olá!";
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Bem-vindo à Gourmeria.jp</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;'>
            <div style='text-align: center; margin-bottom: 30px;'>
                <h1 style='color: #d4af37; margin-bottom: 10px;'>Gourmeria.jp</h1>
                <h2 style='color: #2c1810;'>Bem-vindo!</h2>
            </div>
            
            <div style='margin-bottom: 30px;'>
                <p>{$greeting}</p>
                <p>Obrigado por se inscrever na nossa newsletter!</p>
                <p>Agora você receberá:</p>
                <ul style='padding-left: 20px;'>
                    <li>Novidades sobre nossos chocolates artesanais</li>
                    <li>Ofertas exclusivas e promoções especiais</li>
                    <li>Dicas sobre nossos produtos do Japão</li>
                    <li>Lançamentos em primeira mão</li>
                </ul>
            </div>
            
            <div style='background: #f8f9fa; padding: 20px; border-radius: 10px; text-align: center;'>
                <h3 style='color: #2c1810; margin-bottom: 15px;'>Conheça nossos produtos</h3>
                <p>Explore nossa seleção de chocolates artesanais japoneses de alta qualidade.</p>
                <a href='https://gourmeria.jp/products.php' 
                   style='background: #d4af37; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; display: inline-block; margin-top: 10px;'>
                    Ver Produtos
                </a>
            </div>
            
            <div style='text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; color: #666; font-size: 14px;'>
                <p>Gourmeria.jp - Chocolates Artesanais do Japão</p>
            </div>
        </body>
        </html>
        ";
    }
    
    public function getEmailStats() {
        $stats = [];
        
        // Emails enviados hoje
        $result = $this->db->fetch(
            "SELECT COUNT(*) as count FROM email_logs WHERE DATE(sent_at) = CURDATE() AND status = 'sent'"
        );
        $stats['today'] = $result['count'];
        
        // Emails enviados este mês
        $result = $this->db->fetch(
            "SELECT COUNT(*) as count FROM email_logs WHERE MONTH(sent_at) = MONTH(CURDATE()) AND YEAR(sent_at) = YEAR(CURDATE()) AND status = 'sent'"
        );
        $stats['month'] = $result['count'];
        
        // Total de inscritos na newsletter
        $result = $this->db->fetch(
            "SELECT COUNT(*) as count FROM newsletter_subscribers WHERE status = 'active'"
        );
        $stats['subscribers'] = $result['count'];
        
        // Taxa de falha nos últimos 30 dias
        $result = $this->db->fetch(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
             FROM email_logs 
             WHERE sent_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"
        );
        $stats['failure_rate'] = $result['total'] > 0 ? ($result['failed'] / $result['total']) * 100 : 0;
        
        return $stats;
    }
}

// Função global para obter instância do sistema de email
function getEmailSystem() {
    static $emailSystem = null;
    if ($emailSystem === null) {
        $emailSystem = new EmailSystem();
    }
    return $emailSystem;
}
?>