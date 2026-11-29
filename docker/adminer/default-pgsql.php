<?php

// Adminer-Plugin (nur Dev): wählt im Login-Formular PostgreSQL statt MySQL vor.
// Eingebunden über compose.override.yaml nach /var/www/html/plugins-enabled/.
return new class extends \Adminer\Plugin {
    public function loginFormField($name, $heading, $value)
    {
        // Nur das Feld "System", und nur wenn kein anderer Treiber per URL gewählt ist
        if ($name !== 'driver' || isset($_GET['server'])) {
            return null;
        }

        $value = str_replace('<option value="server" selected>', '<option value="server">', $value);
        $value = str_replace('<option value="pgsql">', '<option value="pgsql" selected>', $value);

        return $heading . $value . "\n";
    }
};
