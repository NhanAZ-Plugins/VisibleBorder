<?php

declare(strict_types=1);

$project = dirname(__DIR__);
$artifact = $argv[1] ?? '';
$metadataPath = $argv[2] ?? '';
$virion = $argv[3] ?? $project . '/virions/ResourcePackManager';
$expectedDevToolsVersion = $argv[4] ?? null;
if($artifact === '' || $metadataPath === '' || !is_file($artifact) || !is_file($metadataPath)){
	throw new RuntimeException('Expected a PHAR and its DevTools metadata');
}
$metadata = json_decode((string) file_get_contents($metadataPath), true, 512, JSON_THROW_ON_ERROR);
if(!is_array($metadata) ||
	($metadata['schema_version'] ?? null) !== 1 ||
	($metadata['success'] ?? false) !== true ||
	($metadata['command'] ?? null) !== 'build' ||
	($metadata['tool']['name'] ?? null) !== 'DevTools' ||
	(!is_string($metadata['tool']['version'] ?? null) || preg_match('/^\d+\.\d+\.\d+$/', $metadata['tool']['version']) !== 1 || ($expectedDevToolsVersion !== null && $metadata['tool']['version'] !== $expectedDevToolsVersion))){
	throw new RuntimeException('Unexpected DevTools build metadata');
}
$digest = hash_file('sha256', $artifact);
if($digest === false || $digest !== ($metadata['data']['sha256'] ?? null)){
	throw new RuntimeException('PHAR digest does not match build metadata');
}
if(($metadata['data']['plugin']['name'] ?? null) !== 'VisibleBorder' || ($metadata['data']['plugin']['version'] ?? null) !== '1.0.1'){
	throw new RuntimeException('Unexpected plugin identity in build metadata');
}
$phar = new Phar($artifact);
$required = [
	'plugin.yml',
	'LICENSE',
	'src/NhanAZ/VisibleBorder/Main.php',
	'resources/VisibleBorder/manifest.json',
	'META-INF/virions/ResourcePackManager/LICENSE',
];
foreach($required as $path){
	if(!$phar->offsetExists($path)){
		throw new RuntimeException("Missing PHAR entry: {$path}");
	}
}
$pluginYml = $phar['plugin.yml']->getContent();
if(preg_match('/^version:[ \t]*1\.0\.1\r?$/m', $pluginYml) !== 1){
	throw new RuntimeException('Unexpected plugin version');
}
$manifest = json_decode($phar['resources/VisibleBorder/manifest.json']->getContent(), true, 512, JSON_THROW_ON_ERROR);
if(!is_array($manifest) || ($manifest['header']['version'] ?? null) !== [1, 0, 0]){
	throw new RuntimeException('Unexpected resource pack version');
}
$sourceFound = false;
foreach(new RecursiveIteratorIterator($phar) as $file){
	$path = $file->getPathname();
	if(preg_match('~src/NhanAZ/VisibleBorder/_DevTools/ResourcePackManager_[a-f0-9]+/ResourcePackManager\.php$~', $path) === 1){
		$sourceFound = true;
		break;
	}
}
if(!$sourceFound){
	throw new RuntimeException('Shaded ResourcePackManager source is missing');
}
$normalize = static fn(string $text): string => str_replace(["\r\n", "\r"], "\n", $text);
$pluginLicense = file_get_contents($project . '/LICENSE');
$virionLicense = file_get_contents($virion . '/LICENSE');
if($pluginLicense === false || $normalize($phar['LICENSE']->getContent()) !== $normalize($pluginLicense)){
	throw new RuntimeException('Plugin license differs from source');
}
if($virionLicense === false || $normalize($phar['META-INF/virions/ResourcePackManager/LICENSE']->getContent()) !== $normalize($virionLicense)){
	throw new RuntimeException('ResourcePackManager license differs from source');
}
$resourcePackManagerDependencies = array_values(array_filter(
	$metadata['data']['dependencies'] ?? [],
	static fn(mixed $dependency): bool => is_array($dependency) && ($dependency['name'] ?? null) === 'ResourcePackManager',
));
if(count($resourcePackManagerDependencies) !== 1 ||
	($resourcePackManagerDependencies[0]['version'] ?? null) !== '2.1.0' ||
	($resourcePackManagerDependencies[0]['antigen'] ?? null) !== 'AxolotlBucketLabs\\ResourcePackManager'){
	throw new RuntimeException('Unexpected ResourcePackManager version');
}
echo "VisibleBorder PHAR verification passed\n";
