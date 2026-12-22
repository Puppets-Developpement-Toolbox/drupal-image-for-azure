<?php
/**
 * This file will copied to web/ on deploy,
 * called from the azure pipeline on deploy,
 * and deleted
 */

use Symfony\Component\Process\Process;

$attendu = getenv('DEPLOY_TOKEN');
$recu = $_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? '';
if ($attendu === false || $attendu === '' || !hash_equals($attendu, $recu)) {
    http_response_code(403);
    exit; 
}

// HEAD verb is used to check if the endpoint is available
if ($_SERVER['REQUEST_METHOD'] === 'HEAD' || isset($_GET['healthcheck'])) return;

require_once "autoload.php";
header("Content-Type: text/event-stream");
header("Cache-Control: no-cache");
set_time_limit(20 * 60); // timeline 20minutes

function run($cmd)
{
    $appRoot = __DIR__ . "/..";
    $process = new Process($cmd, $appRoot);
    $process->setTimeout(45 * 60);
    try {
        $process->mustRun(function ($type, $buffer) {
            $lines = explode("\n", $buffer);
            $prefix = Process::ERR === $type ? "ERR > " : "OUT > ";
            foreach ($lines as $line) {
                echo "{$prefix}{$line}\n";
            }
            flush();
            ob_flush();
        });
        return $process->isSuccessful();
    } catch (Exception $e) {
        echo "ERR > " . $e->getMessage() . "\n";
        return false;
    }
}

$cmd = ["drupal-deploy"];
if(!empty($_GET['action'])){
    $action = $_GET['action'];
    if(!is_string($action) || !preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $action)){
        throw new Exception("Invalid action");
    }
    $cmd[] = $action;
    // Site facultatif : le domaine est passé en argument à drupal-deploy
    // (tableau Process, pas de shell), après validation stricte.
    if(isset($_GET['site'])){
        $site = $_GET['site'];
        if(!is_string($site) || !preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $site)){
            throw new Exception("Invalid site");
        }
        $cmd[] = $site;
    }
}

// Run deploy scripts
$isSuccessful = run($cmd);


if (!$isSuccessful) {
  $appRoot = __DIR__ . "/..";
  if (file_exists("{$appRoot}/premep.sql")) {
    // restore database
    echo "###### Rolback deploy\n";
    $isSuccessful = run(["drupal-deploy-rollback"]);
  }

  throw new Exception("Error on deploy script");
}

echo "DEPLOY OK";
