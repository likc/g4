<?php
// logout.php
// Sistema de logout para Gourmeria

require_once 'includes/auth.php';

$auth = getAuth();

// Verificar se o usuário está logado
if (!$auth->isLoggedIn()) {
    header('Location: /');
    exit;
}

// Realizar logout
$auth->logout();

// Redirecionar com mensagem de confirmação
$redirectUrl = $_GET['redirect'] ?? '/';

// Se a URL de redirecionamento for admin ou account, redirecionar para home
if (strpos($redirectUrl, '/admin/') !== false || strpos($redirectUrl, '/account/') !== false) {
    $redirectUrl = '/';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Saindo... - Gourmeria.jp</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #2c1810 0%, #5d3a2b 50%, #d4af37 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .logout-container {
            text-align: center;
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 3rem;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            max-width: 500px;
            width: 90%;
        }
        
        .logout-icon {
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            animation: pulse 2s infinite;
        }
        
        .logout-icon i {
            font-size: 2rem;
            color: #d4af37;
        }
        
        .logout-title {
            font-size: 2rem;
            margin-bottom: 1rem;
            color: #d4af37;
        }
        
        .logout-message {
            font-size: 1.1rem;
            margin-bottom: 2rem;
            opacity: 0.9;
            line-height: 1.6;
        }
        
        .logout-actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        .btn {
            display: inline-block;
            padding: 1rem 2rem;
            background: #d4af37;
            color: #2c1810;
            text-decoration: none;
            border-radius: 50px;
            font-weight: bold;
            transition: all 0.3s;
            border: 2px solid #d4af37;
        }
        
        .btn:hover {
            background: transparent;
            color: #d4af37;
            text-decoration: none;
        }
        
        .btn-secondary {
            background: transparent;
            color: white;
            border: 2px solid rgba(255, 255, 255, 0.3);
        }
        
        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border-color: rgba(255, 255, 255, 0.5);
        }
        
        .countdown {
            margin-top: 2rem;
            font-size: 0.9rem;
            opacity: 0.7;
        }
        
        @keyframes pulse {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
            100% {
                transform: scale(1);
            }
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .logout-container {
            animation: fadeInUp 0.8s ease;
        }
        
        @media (max-width: 768px) {
            .logout-container {
                padding: 2rem;
            }
            
            .logout-title {
                font-size: 1.5rem;
            }
            
            .logout-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="logout-container">
        <div class="logout-icon">
            <i class="fas fa-sign-out-alt"></i>
        </div>
        
        <h1 class="logout-title">Logout Realizado</h1>
        
        <p class="logout-message">
            Você saiu da sua conta com sucesso.<br>
            Obrigado por visitar a Gourmeria.jp!
        </p>
        
        <div class="logout-actions">
            <a href="/" class="btn">
                <i class="fas fa-home"></i> Página Inicial
            </a>
            <a href="/login.php" class="btn-secondary">
                <i class="fas fa-sign-in-alt"></i> Entrar Novamente
            </a>
        </div>
        
        <div class="countdown">
            Redirecionando em <span id="countdown">5</span> segundos...
        </div>
    </div>

    <script>
        // Countdown e redirecionamento automático
        let countdown = 5;
        const countdownElement = document.getElementById('countdown');
        
        const timer = setInterval(() => {
            countdown--;
            countdownElement.textContent = countdown;
            
            if (countdown <= 0) {
                clearInterval(timer);
                window.location.href = '<?= addslashes($redirectUrl) ?>';
            }
        }, 1000);
        
        // Permitir cancelar o redirecionamento clicando em qualquer lugar
        document.addEventListener('click', () => {
            clearInterval(timer);
            countdownElement.parentElement.textContent = 'Redirecionamento cancelado.';
        });
        
        // Adicionar efeito de partículas (opcional)
        function createParticle() {
            const particle = document.createElement('div');
            particle.style.position = 'fixed';
            particle.style.width = '4px';
            particle.style.height = '4px';
            particle.style.background = '#d4af37';
            particle.style.borderRadius = '50%';
            particle.style.pointerEvents = 'none';
            particle.style.zIndex = '9999';
            particle.style.left = Math.random() * window.innerWidth + 'px';
            particle.style.top = '-10px';
            
            document.body.appendChild(particle);
            
            const animation = particle.animate([
                { transform: 'translateY(-10px)', opacity: 1 },
                { transform: `translateY(${window.innerHeight + 10}px)`, opacity: 0 }
            ], {
                duration: 3000 + Math.random() * 2000,
                easing: 'cubic-bezier(0.25, 0.46, 0.45, 0.94)'
            });
            
            animation.onfinish = () => particle.remove();
        }
        
        // Criar partículas ocasionalmente
        setInterval(createParticle, 500);
    </script>
</body>
</html>