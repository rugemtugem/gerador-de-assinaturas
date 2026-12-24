<?php
/**
 * Admin Panel — Command Center v2.0
 * Router principal com login + sidebar layout
 */
require_once __DIR__ . '/helpers.php';
start_session();

// ===== LOGOUT =====
// só sai com o token da sessão, para link de fora não derrubar o login
if (isset($_GET['logout'])) {
    if (isset($_SESSION['admin']) && hash_equals(csrf_token(), (string) ($_GET['t'] ?? ''))) {
        log_action('logout', 'Sessão encerrada', 'ok');
        $_SESSION = [];
        session_destroy();
    }
    header('Location: admin.php');
    exit;
}

// ===== CONFIG =====
$config = get_config();

// ===== LOGIN =====
if (!isset($_SESSION['admin'])) {
    require __DIR__ . '/entrada.php';
    exit;
}

// ===== SESSION TIMEOUT CHECK =====
auth_check();

// ===== MAINTENANCE MODE CHECK =====
$maintenance = !empty($config['system']['maintenance_mode']);
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0a0a0f">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token()) ?>">
    <title>Admin — <?= htmlspecialchars($config['system']['site_name'] ?? 'Rugemtugem') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('admin.css') ?>">
    <link rel="icon" type="image/webp" href="../img/logo-nova.webp">
</head>

<body class="admin-body">

    <!-- Mobile backdrop -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="admin-layout">
        <!-- ===== SIDEBAR ===== -->
        <aside class="admin-sidebar">
            <div class="sidebar-brand">
                <img src="../img/logo-nova.webp" alt="Logo">
                <div>
                    <div class="brand-text">Rugemtugem</div>
                    <div class="brand-sub">Command Center</div>
                </div>
            </div>

            <nav class="sidebar-nav">
                <div class="sidebar-section-label">Visão Geral</div>
                <a class="sidebar-link active" data-section="dashboard">
                    <i class="bi bi-grid-1x2"></i> Dashboard
                </a>

                <div class="sidebar-section-label">Gestão</div>
                <a class="sidebar-link" data-section="uploads">
                    <i class="bi bi-images"></i> Uploads
                </a>
                <a class="sidebar-link" data-section="logs">
                    <i class="bi bi-journal-text"></i> Logs
                </a>

                <div class="sidebar-section-label">Admin</div>
                <a class="sidebar-link" data-section="settings">
                    <i class="bi bi-gear"></i> Configurações
                </a>
            </nav>

            <div class="sidebar-footer">
                <a href="?logout=1&amp;t=<?= htmlspecialchars(csrf_token()) ?>" class="btn-logout">
                    <i class="bi bi-box-arrow-left"></i> Sair
                </a>
            </div>
        </aside>

        <!-- ===== MAIN ===== -->
        <main class="admin-main">
            <!-- Header -->
            <header class="admin-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <button class="mobile-toggle" id="mobileToggle">
                        <i class="bi bi-list"></i>
                    </button>
                    <span class="header-title" id="headerTitle">Dashboard</span>
                </div>
                <div class="header-badges">
                    <?php if ($maintenance): ?>
                        <span class="status-badge"
                            style="background:rgba(243,156,18,0.1);color:var(--warning);border:1px solid rgba(243,156,18,0.2);">
                            <i class="bi bi-tools"></i> Manutenção
                        </span>
                    <?php endif; ?>
                    <span class="status-badge online">
                        <span class="status-dot"></span> Online
                    </span>
                </div>
            </header>

            <!-- Content Area -->
            <div class="admin-content">
                <?php if ($maintenance): ?>
                    <div class="maintenance-banner">
                        <i class="bi bi-exclamation-triangle"></i> Modo manutenção ativado — o frontend principal está
                        desabilitado.
                    </div>
                <?php endif; ?>

                <!-- Dashboard Section -->
                <div class="admin-section active" id="section-dashboard">
                    <?php include __DIR__ . '/sections/dashboard.php'; ?>
                </div>

                <!-- Uploads Section -->
                <div class="admin-section" id="section-uploads">
                    <?php include __DIR__ . '/sections/uploads.php'; ?>
                </div>

                <!-- Logs Section -->
                <div class="admin-section" id="section-logs">
                    <?php include __DIR__ . '/sections/logs.php'; ?>
                </div>

                <!-- Settings Section -->
                <div class="admin-section" id="section-settings">
                    <?php include __DIR__ . '/sections/settings.php'; ?>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= asset('admin.js') ?>"></script>
</body>

</html>