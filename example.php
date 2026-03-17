<?php
	
	use uniko\envLoader;
	
	require_once 'src/envloader.php';
	
	try {
		
		$loader = new envLoader( __DIR__ );
		$loader->setReplace( [ '#DOCUMENTROOT#' => $_SERVER['DOCUMENT_ROOT'] ] );
		$result = $loader->load( TRUE ); // ['mode' => 'dev', 'env' => $_ENV]
		
		echo '<pre>';
		
		var_dump(
			$loader->isDev(),              // true sur localhost
			$loader->isProd(),             // true en production
			$loader->getMode(),            // 'dev' | 'prod'
			
			$_ENV,
			$_SERVER,
			
			$loader->getDefinedConstants(),
			
			MODE,
			ISDEV,
			ISPROD,
			APP_VERSION,
			
			$result
		);
		
	} catch ( Exception $e ) {
		echo $e->getMessage();
	}
	