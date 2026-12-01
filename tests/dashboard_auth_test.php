<?php
$config = var_export(dirname(__DIR__) . '/config/config.php', true);
$code = 'define("REP_APP", true); require ' . $config . '; '
    . '$_SERVER["PHP_AUTH_USER"] = "admin"; $_SERVER["PHP_AUTH_PW"] = getenv("TEST_PASSWORD"); '
    . 'rep_dashboard_require_admin(); echo "allowed";';
foreach (array('correct-password' => true, 'wrong-password' => false) as $supplied => $allowed) {
    $process = proc_open(array(PHP_BINARY, '-r', $code), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
        $pipes, null, array('DASHBOARD_ADMIN_PASSWORD' => 'correct-password', 'TEST_PASSWORD' => $supplied));
    if (!is_resource($process)) throw new RuntimeException('Cannot start PHP auth test.');
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0 || $error !== '' || ($output === 'allowed') !== $allowed) {
        throw new RuntimeException('Admin auth failed for ' . $supplied . ': ' . $error);
    }
}
echo "Dashboard admin auth: OK\n";
