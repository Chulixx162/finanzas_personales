<?php
$active = 'categorias';

if (!isset($categorias)) {
    require_once __DIR__ . '/../../controllers/categoriesController.php';
}

$base = $base ?? (function_exists('app_base') ? app_base() : '../../');
$h    = $h ?? static fn($texto): string => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Categorías - Finanzas</title>
    <link rel="stylesheet" href="<?= $h($base) ?>public/css/categories.css?v=<?= filemtime(__DIR__ . '/../../public/css/categories.css') ?>">
    <link rel="icon" href="<?= $h($base) ?>public/img/icon.webp" type="image/x-icon">
    <link rel="stylesheet" href="<?= $h($base) ?>public/css/layout.css">
    <link rel="stylesheet" href="<?= $h($base) ?>public/css/alerts.css?v=<?= filemtime(__DIR__ . '/../../public/css/alerts.css') ?>">
    <link rel="stylesheet" href="<?= $h($base) ?>public/css/filters.css?v=<?= filemtime(__DIR__ . '/../../public/css/filters.css') ?>">
    <link rel="stylesheet" href="<?= $h($base) ?>public/css/responsive_cards.css?v=<?= filemtime(__DIR__ . '/../../public/css/responsive_cards.css') ?>">
</head>

<body>

    <?php require_once __DIR__ . '/../layouts/navbar.php'; ?>

    <main class="container">
        <div class="page-header">
            <div>
                <h1>Mis Categorías</h1>
                <p class="subtitle">Administra y clasifica tus rubros financieros</p>
            </div>
            <a href="create.php" class="btn btn-primary">+ Nueva Categoría</a>
        </div>

        <?php if (!empty($aviso)): ?>
            <div id="avisoData" hidden
                data-tipo="<?= htmlspecialchars($aviso[0]) ?>"
                data-texto="<?= htmlspecialchars($aviso[1]) ?>"></div>
        <?php endif; ?>

        <div class="card filter-card filter-card--search" role="search">
            <div class="filter-grid">
                <div class="filter-field">
                    <label for="searchInput">Buscar</label>
                    <input type="text" id="searchInput" class="filter-control" placeholder="Buscar categoría..." autocomplete="off">
                </div>
                <div class="filter-actions">
                    <button type="button" class="filter-btn filter-btn--clear" data-filter-clear>Limpiar filtros</button>
                </div>
            </div>
        </div>

        <div class="card table-card">
            <table class="data-table data-table--cards tabla-categorias" id="categoriesTable">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th class="text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($categorias)): ?>
                        <tr class="empty-row">
                            <td colspan="3">No tienes categorías registradas aún.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($categorias as $cat): ?>
                            <tr>
                                <td class="category-name c-name">
                                    <?= htmlspecialchars($cat['nombre']) ?>
                                </td>
                                <td class="c-desc">
                                    <?= htmlspecialchars($cat['descripcion'] ?? 'Sin descripción') ?>
                                </td>
                                <td class="text-right actions-cell c-actions">
                                    <a href="editar.php?id=<?= urlencode($cat['id']) ?>"
                                        class="btn-action btn-edit" title="Editar">
                                        Editar
                                    </a>
                                    <form action="../../controllers/categoriesController.php?action=delete" method="POST" class="delete-form">
                                        <?= \App\Core\Csrf::inputField() ?>
                                        <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                        <button type="submit"
                                            class="btn-action btn-delete"
                                            data-name="<?= htmlspecialchars($cat['nombre']) ?>" title="Eliminar">
                                            Eliminar
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="../../public/js/alerts.js?v=<?= filemtime(__DIR__ . '/../../public/js/alerts.js') ?>"></script>
    <script src="../../public/js/filters.js?v=<?= filemtime(__DIR__ . '/../../public/js/filters.js') ?>"></script>
    <script src="../../public/js/categories.js?v=<?= filemtime(__DIR__ . '/../../public/js/categories.js') ?>"></script>

    <?php require_once __DIR__ . '/../layouts/footer.php'; ?>

</body>

</html>