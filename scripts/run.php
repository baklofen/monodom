<?php

$args = $argv;
array_shift($args); // имя скрипта

$configPath = '/project.yaml';
$fromStep = null;
$onlySteps = null;

foreach ($args as $arg) {
	if (str_starts_with($arg, '--from=')) {
		$fromStep = (int)substr($arg, 7);
	} elseif (str_starts_with($arg, '--only=')) {
		$onlySteps = array_map('intval', explode(',', substr($arg, 7)));
	} else {
		$configPath = $arg;
	}
}

if (!file_exists($configPath)) {
	fwrite(STDERR, "Конфиг не найден: $configPath\n");
	exit(1);
}

$steps = [
	'10-install-modx.php',
	'20-install-packages.php',
	'25-apply-settings.php',
	'30-create-categories.php',
	'40-create-elements.php',
	'50-create-tvs.php',
	'60-create-resources.php',
];

$scriptDir = __DIR__;

foreach ($steps as $step) {
	$stepNum = (int)explode('-', $step)[0];

	if ($onlySteps !== null && !in_array($stepNum, $onlySteps, true)) {
		continue;
	}
	if ($onlySteps === null && $fromStep !== null && $stepNum < $fromStep) {
		continue;
	}

	$path = "$scriptDir/$step";
	if (!file_exists($path)) {
		fwrite(STDERR, "Пропускаю отсутствующий скрипт: $step\n");
		continue;
	}

	echo "\n==================================================\n";
	echo "=== ШАГ: $step\n";
	echo "==================================================\n";

	passthru('php ' . escapeshellarg($path) . ' ' . escapeshellarg($configPath), $code);

	if ($code !== 0) {
		fwrite(STDERR, "\n✗ Шаг '$step' завершился с ошибкой (код $code). Останавливаюсь.\n");
		exit($code);
	}
}

echo "\n✓ Все шаги выполнены успешно.\n";
exit(0);