<?php
/**
 * Offline catalog enrichment.
 *
 * @package RSISmartSearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Implement RSISS Local functionality.
 */
class RSISSLOCAL_Local {
	/**
	 * Generate conservative dictionary matches, not invented semantic synonyms.
	 *
	 * @since 1.1.0
	 * @param string $text            Input text.
	 * @param string $lang            Catalog language code.
	 * @param array  $custom_synonyms Configured synonym groups.
	 * @return string
	 */
	public static function synonyms( $text, $lang, $custom_synonyms = array() ) {
		$groups = array(
			'en' => array( 't shirt|tee|tshirt', 'laptop|notebook|portable computer', 'smartphone|mobile phone|cell phone', 'sneakers|trainers', 'refrigerator|fridge', 'colour|color', 'module|plugin|addon|add on|extension', 'import|data import|bulk import', 'export|data export', 'ecommerce|e commerce|online store|webshop', 'search engine|site search|product search', 'discount|price reduction|markdown', 'invoice|bill', 'shipping|delivery', 'shopping cart|basket', 'template|theme', 'usb flash drive|thumb drive|memory stick', 'television|tv', 'trousers|pants', 'jumper|sweater', 'sofa|couch', 'rucksack|backpack', 'eyeglasses|spectacles', 'washing machine|washer', 'sunglasses|sun glasses', 'headphones|earphones', 'bicycle|bike', 'suitcase|travel case', 'mug|coffee mug', 'cushion|throw pillow', 'sweatshirt|sweat shirt', 'hoodie|hooded sweatshirt' ),
			'es' => array( 'ordenador|computadora|computador', 'portátil|laptop|notebook', 'teléfono móvil|celular|smartphone', 'zapatillas|deportivas|tenis', 'champú|shampoo', 'frigorífico|nevera|heladera', 'módulo|plugin|addon|extensión', 'importación|importar', 'exportación|exportar', 'comercio electrónico|ecommerce|tienda online', 'buscador|motor de búsqueda', 'descuento|rebaja', 'envío|entrega', 'carrito|cesta', 'plantilla|tema|theme', 'auriculares|audífonos|cascos', 'memoria usb|pendrive', 'ratón|mouse', 'camiseta|remera|playera', 'vaqueros|jeans', 'maletero|baúl', 'gafas|anteojos|lentes', 'televisor|tv', 'sofá|sillón', 'mochila|morral', 'bicicleta|bici', 'sudadera con capucha|hoodie', 'zumo|jugo', 'lavadora|lavarropas', 'bolígrafo|lapicera|pluma', 'calcetines|medias' ),
			'fr' => array( 'ordinateur portable|laptop|pc portable', 'téléphone portable|smartphone|mobile', 'baskets|sneakers', 'réfrigérateur|frigo', 'module|plugin|extension', 'importation|import', 'exportation|export', 'commerce électronique|ecommerce|boutique en ligne', 'moteur de recherche|recherche produit', 'remise|réduction', 'livraison|expédition', 'panier|chariot', 'thème|template', 'clé usb|clef usb', 't shirt|tee shirt', 'canapé|divan', 'vélo|bicyclette', 'sweat à capuche|hoodie', 'téléviseur|tv', 'jean|denim', 'machine à laver|lave linge', 'lunettes de soleil|lunettes solaires', 'stylo à bille|bic', 'sac à dos|backpack', 'shampooing|shampoing' ),
			'it' => array( 'computer portatile|laptop|notebook', 'telefono cellulare|smartphone|telefonino', 'scarpe da ginnastica|sneakers', 'frigorifero|frigo', 'modulo|plugin|addon', 'tema|template', 'chiavetta usb|pen drive', 'maglietta|t shirt', 'divano|sofà', 'bicicletta|bici', 'felpa con cappuccio|hoodie', 'televisore|tv', 'jeans|blue jeans', 'lavatrice|macchina da lavare', 'occhiali da sole|occhiali solari', 'zaino|backpack', 'shampoo|sciampo' ),
		);
		$groups = array_map(
			function ( $group ) {
				return explode( '|', $group );
			},
			$groups[ $lang ] ?? array()
		);
		foreach ( $custom_synonyms as $term => $variants ) {
			if ( is_string( $term ) && is_array( $variants ) ) {
				$groups[] = array_merge( array( $term ), array_filter( $variants, 'is_string' ) );}
		}
		$norm = preg_replace( '/[^\pL\pN]+/u', ' ', RSISSLOCAL_Core::norm( $text ) );
		$out  = array();
		foreach ( $groups as $group ) {
			foreach ( $group as $term ) {
				$word   = preg_replace( '/[^\pL\pN]+/u', ' ', RSISSLOCAL_Core::norm( $term ) );
				$plural = in_array( $lang, array( 'en', 'es', 'fr' ), true ) ? '(?:s|es)?' : '';
				if ( '' !== $word && preg_match( '/(?<![\pL\pN])' . preg_quote( $word, '/' ) . $plural . '(?![\pL\pN])/u', $norm ) ) {
					foreach ( $group as $variant ) {
						if ( RSISSLOCAL_Core::norm( $variant ) !== $word ) {
							$out[] = $variant;}
					}
				}
			}
		}
		return implode( ', ', array_slice( array_values( array_unique( $out ) ), 0, 80 ) );
	}
	/**
	 * Extract physical image descriptors.
	 *
	 * @since 1.1.0
	 * @param string $bytes Binary image data.
	 * @param string $lang  Catalog language code.
	 * @return array
	 */
	public static function tags( $bytes, $lang ) {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return array();
		}$im = RSISSLOCAL_Image::open_image( $bytes );
		if ( ! $im ) {
			return array();
		}$tags = self::describe( $im, $lang );
		unset( $im );
		return $tags;}
	/**
	 * Describe.
	 *
	 * @since 1.1.0
	 * @param mixed $im   Im argument.
	 * @param mixed $lang Lang argument.
	 * @return mixed Result of the operation.
	 */
	public static function describe( $im, $lang ) {
		$labels = array(
			'en' => array( 'black', 'white', 'gray', 'red', 'orange', 'yellow', 'green', 'cyan', 'blue', 'purple', 'pink', 'brown', 'landscape', 'portrait', 'square', 'light image', 'dark image', 'high contrast', 'white background', 'uniform background' ),
			'es' => array( 'negro', 'blanco', 'gris', 'rojo', 'naranja', 'amarillo', 'verde', 'cian', 'azul', 'violeta', 'rosa', 'marrón', 'horizontal', 'vertical', 'cuadrado', 'imagen clara', 'imagen oscura', 'alto contraste', 'fondo blanco', 'fondo uniforme' ),
			'fr' => array( 'noir', 'blanc', 'gris', 'rouge', 'orange', 'jaune', 'vert', 'cyan', 'bleu', 'violet', 'rose', 'marron', 'horizontal', 'vertical', 'carré', 'image claire', 'image sombre', 'contraste élevé', 'fond blanc', 'fond uniforme' ),
			'it' => array( 'nero', 'bianco', 'grigio', 'rosso', 'arancione', 'giallo', 'verde', 'ciano', 'blu', 'viola', 'rosa', 'marrone', 'orizzontale', 'verticale', 'quadrato', 'immagine chiara', 'immagine scura', 'contrasto elevato', 'sfondo bianco', 'sfondo uniforme' ),
		);
		$t      = $labels[ $lang ] ?? $labels['en'];
		$w      = imagesx( $im );
		$h      = imagesy( $im );
		$sample = imagecreatetruecolor( 32, 32 );
		imagefill( $sample, 0, 0, imagecolorallocate( $sample, 255, 255, 255 ) );
		imagecopyresampled( $sample, $im, 0, 0, 0, 0, 32, 32, $w, $h );
		$counts = array_fill( 0, 12, 0 );
		$sum    = 0;
		$sq     = 0;
		$edge   = array();
		for ( $y = 0;$y < 32;$y++ ) {
			for ( $x = 0;$x < 32;$x++ ) {
				$v    = imagecolorat( $sample, $x, $y );
				$r    = ( $v >> 16 ) & 255;
				$g    = ( $v >> 8 ) & 255;
				$b    = $v & 255;
				$max  = max( $r, $g, $b );
				$min  = min( $r, $g, $b );
				$d    = $max - $min;
				$lum  = .299 * $r + .587 * $g + .114 * $b;
				$sum += $lum;
				$sq  += $lum * $lum;
				if ( $max < 48 ) {
					$c = 0;
				} elseif ( $min > 225 ) {
					$c = 1;
				} elseif ( $d < 30 ) {
					$c = 2;
				} else {
					$hue = $max === $r ? 60 * fmod( ( $g - $b ) / $d, 6 ) : ( $max === $g ? 60 * ( ( $b - $r ) / $d + 2 ) : 60 * ( ( $r - $g ) / $d + 4 ) );
					if ( $hue < 0 ) {
						$hue += 360;
					}if ( $hue >= 15 && $hue < 55 && $max < 165 ) {
						$c = 11;
					} elseif ( $hue < 15 || $hue >= 345 ) {
						$c = 3;
					} elseif ( $hue < 45 ) {
						$c = 4;
					} elseif ( $hue < 75 ) {
						$c = 5;
					} elseif ( $hue < 165 ) {
						$c = 6;
					} elseif ( $hue < 195 ) {
						$c = 7;
					} elseif ( $hue < 255 ) {
						$c = 8;
					} elseif ( $hue < 300 ) {
						$c = 9;
					} else {
						$c = 10;
					}
				}++$counts[ $c ];
				if ( 0 === $x || 0 === $y || 31 === $x || 31 === $y ) {
					$edge[] = $c;
				}
			}
		}unset( $sample );
		arsort( $counts );
		$out = array();
		foreach ( array_slice( $counts, 0, 3, true ) as $c => $n ) {
			if ( $n >= 82 ) {
				$out[] = $t[ $c ];
			}
		}$ratio = $w / $h;
		$out[]  = $t[ $ratio > 1.15 ? 12 : ( $ratio < .87 ? 13 : 14 ) ];
		$mean   = $sum / 1024;
		if ( $mean > 180 ) {
			$out[] = $t[15];
		} elseif ( $mean < 85 ) {
			$out[] = $t[16];
		}if ( sqrt( max( 0, $sq / 1024 - $mean * $mean ) ) > 65 ) {
			$out[] = $t[17];
		}$ec = array_count_values( $edge );
		if ( ( $ec[1] ?? 0 ) >= .9 * count( $edge ) ) {
			$out[] = $t[18];
		} elseif ( max( $ec ) >= .95 * count( $edge ) ) {
			$out[] = $t[19];
		}return array_values( array_unique( $out ) );
	}
}
