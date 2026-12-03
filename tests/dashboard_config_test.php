<?php
// Keep registry tests away from live site tokens.
$testDir = sys_get_temp_dir() . '/replicator-test-' . getmypid();
if (!mkdir($testDir, 0700) && !is_dir($testDir)) throw new RuntimeException('Cannot create test directory.');
putenv('REPLICATOR_SITES_FILE=' . $testDir . '/sites.ini');
putenv('REPLICATOR_DATA_DIR=' . $testDir);
define('REP_APP', true);
require dirname(__DIR__) . '/config/config.php';
if (REP_DASHBOARD_VERSION !== '1.6.8') throw new RuntimeException('Versi dashboard tidak sesuai.');

$path = rep_dashboard_registry_path();
$testId = 'dashboard_test_' . getmypid();
$otherId = $testId . '_b';

try {
    file_put_contents($path, "[site:legacy]\nname = \"Legacy\"\n");
    $legacy = rep_dashboard_save_site(array('id' => 'legacy', 'name' => 'Legacy'));
    if (!rep_dashboard_token_valid($legacy['token']) || rep_dashboard_find_site_by_token($legacy['token'])['id'] !== 'legacy') {
        throw new RuntimeException('Site lama tanpa token gagal dibuatkan token.');
    }
    $auto = rep_dashboard_save_site(array('id' => 'auto', 'name' => 'Auto', 'token' => ''));
    if (!rep_dashboard_token_valid($auto['token']) || rep_dashboard_sites()['auto']['token'] !== $auto['token']) {
        throw new RuntimeException('Token otomatis tidak tersimpan.');
    }
    $created = rep_dashboard_save_site(array(
        'id' => $testId,
        'name' => 'Dashboard Test',
        'token' => 'test-token-12345678',
    ));
    if ($created['token'] !== 'test-token-12345678') {
        throw new RuntimeException('Token baru tidak tersimpan.');
    }
    if ($legacy['number'] !== 1 || $auto['number'] !== 2 || $created['number'] !== 3) {
        throw new RuntimeException('Nomor site otomatis harus mengikuti site yang sudah terdaftar.');
    }
    $loaded = rep_dashboard_sites();
    if (($loaded[$testId]['token'] ?? null) !== 'test-token-12345678') {
        throw new RuntimeException('Token tidak terbaca kembali.');
    }
    if (array_keys($loaded) !== array('legacy', 'auto', $testId)) {
        throw new RuntimeException('Urutan site harus mengikuti urutan input registry.');
    }
    if (rep_dashboard_find_site_by_token('token-salah-12345678') !== null) {
        throw new RuntimeException('Token yang salah seharusnya ditolak.');
    }
    if (rep_dashboard_find_site_by_token('test-token-12345678')['id'] !== $testId) {
        throw new RuntimeException('Pencarian site berdasarkan token gagal.');
    }

    rep_dashboard_save_site(array(
        'id' => $testId,
        'name' => 'Dashboard Test Edited',
        'token' => '',
    ));
    $loaded = rep_dashboard_sites();
    if ($loaded[$testId]['name'] !== 'Dashboard Test Edited'
        || $loaded[$testId]['token'] !== 'test-token-12345678' || $loaded[$testId]['number'] !== 3) {
        throw new RuntimeException('Edit site tidak mempertahankan token dan nomor lama.');
    }

    $custom = rep_dashboard_save_site(array('id' => $otherId, 'name' => 'Custom Number', 'number' => '40'));
    if ($custom['number'] !== 40) throw new RuntimeException('Nomor site custom tidak tersimpan.');
    $custom = rep_dashboard_save_site(array('id' => $otherId, 'name' => 'Custom Number Edited', 'number' => '41'));
    if ($custom['number'] !== 41) throw new RuntimeException('Edit nomor site custom gagal.');
    try {
        rep_dashboard_save_site(array('id' => 'duplicate_number', 'name' => 'Duplicate Number', 'number' => '41'));
        throw new RuntimeException('Nomor site ganda seharusnya ditolak.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Nomor site sudah dipakai.') throw $error;
    }

    $duplicate = false;
    try {
        rep_dashboard_save_site(array(
            'id' => $otherId,
            'name' => 'Duplicate Token',
            'token' => 'test-token-12345678',
        ));
    } catch (RuntimeException $error) {
        $duplicate = true;
    }
    if (!$duplicate) throw new RuntimeException('Token ganda seharusnya ditolak.');

    $offline = rep_dashboard_evaluate($loaded[$testId], null);
    if ($offline['health'] !== 'offline' || $offline['master_mb'] !== null) {
        throw new RuntimeException('Evaluasi laporan kosong salah.');
    }

    $report = array(
        'schema_version' => 1,
        'agent_id' => 'site-test',
        'version' => '1.5.0',
        'generated_at' => gmdate('c'),
        'interval_sec' => 60,
        'received_at' => gmdate('c'),
        'received_at_epoch' => time(),
        'replication' => array(
            'health' => 'ok',
            'state' => 'ok',
            'cycle_no' => 7,
            'tables_total' => 4,
            'tables_ok' => 4,
            'tables_error' => 0,
            'problems' => array(),
            'message' => 'Siklus selesai',
        ),
        'master' => array('online' => true, 'host' => '192.0.2.10', 'database' => 'app_db', 'size_bytes' => 1048576),
        'backup' => array('online' => true, 'host' => '192.0.2.11', 'database' => 'app_db', 'size_bytes' => 2097152),
        'size_gap_bytes' => 1048576,
    );
    $healthy = rep_dashboard_evaluate($loaded[$testId], $report);
    if ($healthy['machine_online'] !== true || $healthy['health'] !== 'healthy' || $healthy['master_mb'] !== 1.0 || $healthy['backup_mb'] !== 2.0) {
        throw new RuntimeException('Evaluasi laporan sehat salah.');
    }

    $report['master']['online'] = false;
    $dbOffline = rep_dashboard_evaluate($loaded[$testId], $report);
    if ($dbOffline['machine_online'] !== true || $dbOffline['health'] !== 'error') {
        throw new RuntimeException('Database offline tidak berarti mesin kehilangan sinyal.');
    }

    $report['master']['online'] = true;
    $report['backup']['online'] = false;
    $report['received_at_epoch'] = time() - 23 * 3600;
    $stale = rep_dashboard_evaluate($loaded[$testId], $report);
    if ($stale['health'] !== 'stale' || $stale['machine_online'] !== false) {
        throw new RuntimeException('Laporan lama seharusnya melewati batas waktu dan mesin tanpa sinyal.');
    }
    if ($stale['master_online'] !== null || $stale['backup_online'] !== null) {
        throw new RuntimeException('Laporan yang melewati batas waktu tidak boleh menentukan status koneksi database saat ini.');
    }

    rep_dashboard_delete_site($testId);
    if (isset(rep_dashboard_sites()[$testId])) throw new RuntimeException('Hapus site gagal.');

    mkdir($path . '.tmp');
    ob_start();
    try {
        rep_dashboard_save_site(array('id' => 'readonly', 'name' => 'Read Only'));
        throw new RuntimeException('Registry yang gagal ditulis seharusnya ditolak.');
    } catch (RuntimeException $error) {
        if (strpos($error->getMessage(), 'Cannot save site registry') === false) throw $error;
    } finally {
        $output = ob_get_clean();
        rmdir($path . '.tmp');
    }
    if ($output !== '') throw new RuntimeException('Warning PHP bocor ke respons JSON.');
    echo "Dashboard registry + evaluasi laporan: OK\n";
} finally {
    @unlink($path);
    @unlink($path . '.tmp');
    @unlink($path . '.lock');
    @unlink(rep_dashboard_report_path($testId));
    @unlink(rep_dashboard_history_path($testId));
    @rmdir($testDir);
}
