<?php
$fil = __DIR__ . '/wp' . parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( is_file( $fil ) && ! str_ends_with( $fil, '.php' ) ) { return false; }
if ( is_dir( $fil ) && is_file( rtrim( $fil, '/' ) . '/index.php' ) ) { $fil = rtrim( $fil, '/' ) . '/index.php'; }
if ( is_file( $fil ) && str_ends_with( $fil, '.php' ) ) { chdir( dirname( $fil ) ); $_SERVER['SCRIPT_NAME'] = substr( $fil, strlen( __DIR__ . '/wp' ) ); $_SERVER['SCRIPT_FILENAME'] = $fil; require $fil; return; }
chdir( __DIR__ . '/wp' ); $_SERVER['SCRIPT_NAME'] = '/index.php'; require __DIR__ . '/wp/index.php';
