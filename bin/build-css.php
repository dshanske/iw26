<?php
/**
 * Compiles the theme's SCSS into CSS with scssphp.
 *
 * Usage: php bin/build-css.php [--dev]
 *
 * Without arguments, writes both css/default.css (expanded, with a source map)
 * and css/default.min.css (compressed). With --dev, writes only the expanded file.
 *
 * @package IW26
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$iw26_root = dirname( __DIR__ );

if ( ! file_exists( $iw26_root . '/vendor/autoload.php' ) ) {
	fwrite( STDERR, "Run composer install first.\n" );
	exit( 1 );
}

require $iw26_root . '/vendor/autoload.php';

use ScssPhp\ScssPhp\Compiler;
use ScssPhp\ScssPhp\OutputStyle;

/**
 * Compiles sass/default.scss to a CSS file, optionally writing a source map next to it.
 *
 * @param string $root       Theme root directory.
 * @param string $target     Output path, relative to the theme root.
 * @param string $style      An OutputStyle constant.
 * @param bool   $source_map Whether to write a source map.
 * @return void
 */
function iw26_build_css( $root, $target, $style, $source_map ) {
	$source   = 'sass/default.scss';
	$compiler = new Compiler();
	$compiler->setImportPaths( $root . '/sass' );
	$compiler->setOutputStyle( $style );

	if ( $source_map ) {
		$compiler->setSourceMap( Compiler::SOURCE_MAP_FILE );
		$compiler->setSourceMapOptions(
			array(
				'sourceMapURL'      => basename( $target ) . '.map',
				'sourceMapFilename' => basename( $target ),
				'sourceMapBasepath' => $root,
				'sourceRoot'        => '../',
			)
		);
	}

	try {
		$result = $compiler->compileString( file_get_contents( $root . '/' . $source ), $root . '/' . $source );
	} catch ( \Exception $e ) {
		fwrite( STDERR, $e->getMessage() . "\n" );
		exit( 1 );
	}

	$css = $result->getCss();
	if ( $source_map ) {
		$css .= "\n\n/*# sourceMappingURL=" . basename( $target ) . ".map */\n";
		file_put_contents( $root . '/' . $target . '.map', $result->getSourceMap() );
	} else {
		$css .= "\n";
	}

	file_put_contents( $root . '/' . $target, $css );
	echo 'Wrote ' . $target . PHP_EOL;
}

iw26_build_css( $iw26_root, 'css/default.css', OutputStyle::EXPANDED, true );

if ( ! in_array( '--dev', $argv, true ) ) {
	iw26_build_css( $iw26_root, 'css/default.min.css', OutputStyle::COMPRESSED, false );
}
