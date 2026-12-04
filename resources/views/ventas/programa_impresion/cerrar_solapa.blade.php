<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cerrar solapa</title>
</head>
<body>
<script>
(function () {
    if (window.parent && window.parent !== window) {
        window.parent.postMessage({ type: 'erp-workspace-close' }, '*');
        return;
    }
    window.location.replace(@json($urlListado));
})();
</script>
</body>
</html>
