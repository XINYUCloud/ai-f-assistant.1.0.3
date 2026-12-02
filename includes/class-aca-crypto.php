<?php
/**
 * 密钥加密。1.2.1 从 AES-256-CBC 升级到 AES-256-GCM（带认证的加密）。
 *
 * 为什么换：CBC 只加密不认证，理论上有填充预言 / 密文篡改的风险——密文被改过
 * 解密照样出一段乱码，调用方无从知道被动过手脚。GCM 自带认证标签，密文或被
 * 密钥任何一个不对，openssl_decrypt 直接返回 false。
 *
 * 兼容性：老版本存的是裸 base64(iv . ciphertext)，没有前缀。这里 decrypt 时
 * 先看前缀，没有就按旧 CBC 格式解，所以升级后老密钥不会失效；下次保存密钥时
 * 自然写成新的 GCM 格式。
 *
 * 密钥从 wp-config.php 的 AUTH_KEY / AUTH_SALT 等派生。顺带记一句：一开始想用
 * SHA256，但那是单向哈希，加密完解不出来，调用接口又必须传明文，所以只能对称加密。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACA_Crypto {

	const CIPHER = 'aes-256-gcm';
	const LEGACY_CIPHER = 'aes-256-cbc';

	// 新格式密文前缀，用来区分老 CBC 数据（本身不含敏感信息）
	const PREFIX = 'ACA2:';

	private static function get_key() {
		$secret = '';

		if ( defined( 'AUTH_KEY' ) && AUTH_KEY ) {
			$secret .= AUTH_KEY;
		}
		if ( defined( 'AUTH_SALT' ) && AUTH_SALT ) {
			$secret .= AUTH_SALT;
		}
		if ( defined( 'SECURE_AUTH_KEY' ) && SECURE_AUTH_KEY ) {
			$secret .= SECURE_AUTH_KEY;
		}

		if ( '' === $secret ) {
			// 正常生产环境不会走到这里，wp-config.php 里应该都配好了 salts
			$secret = 'aca-fallback-' . site_url() . '-' . DB_NAME;
		}

		return hash( 'sha256', $secret, true );
	}

	/**
	 * 加密。新格式为 PREFIX . base64( iv . tag . ciphertext )。
	 *
	 * @param string $plaintext
	 * @return string|false
	 */
	public static function encrypt( $plaintext ) {
		if ( '' === $plaintext || null === $plaintext ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return false;
		}

		$key    = self::get_key();
		$iv_len = openssl_cipher_iv_length( self::CIPHER );
		if ( false === $iv_len ) {
			return false;
		}
		$iv  = openssl_random_pseudo_bytes( $iv_len );
		$tag = '';

		$ciphertext = openssl_encrypt( $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $ciphertext ) {
			return false;
		}

		return self::PREFIX . base64_encode( $iv . $tag . $ciphertext );
	}

	/**
	 * 解密。带前缀的按 GCM 解（校验 tag），不带前缀的按老 CBC 解。
	 * 任一步失败返回 false，调用方据此提示用户重新填密钥。
	 *
	 * @param string $encoded
	 * @return string|false
	 */
	public static function decrypt( $encoded ) {
		if ( '' === $encoded || null === $encoded ) {
			return '';
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return false;
		}

		$key = self::get_key();

		if ( 0 === strpos( $encoded, self::PREFIX ) ) {
			$raw = base64_decode( substr( $encoded, strlen( self::PREFIX ) ), true );
			if ( false === $raw ) {
				return false;
			}
			$iv_len  = openssl_cipher_iv_length( self::CIPHER );
			$tag_len = 16; // GCM 认证标签固定 16 字节
			if ( false === $iv_len || strlen( $raw ) <= $iv_len + $tag_len ) {
				return false;
			}
			$iv         = substr( $raw, 0, $iv_len );
			$tag        = substr( $raw, $iv_len, $tag_len );
			$ciphertext = substr( $raw, $iv_len + $tag_len );

			$plain = openssl_decrypt( $ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false === $plain ? false : $plain;
		}

		// 老格式：CBC，无认证标签
		$raw = base64_decode( $encoded, true );
		if ( false === $raw ) {
			return false;
		}
		$iv_len = openssl_cipher_iv_length( self::LEGACY_CIPHER );
		if ( false === $iv_len || strlen( $raw ) <= $iv_len ) {
			return false;
		}
		$iv         = substr( $raw, 0, $iv_len );
		$ciphertext = substr( $raw, $iv_len );

		return openssl_decrypt( $ciphertext, self::LEGACY_CIPHER, $key, OPENSSL_RAW_DATA, $iv );
	}

	// 设置页展示用，别把整个密钥糊用户脸上
	public static function mask( $key ) {
		$len = strlen( $key );
		if ( $len <= 8 ) {
			return str_repeat( '*', $len );
		}
		return substr( $key, 0, 4 ) . str_repeat( '*', max( 4, $len - 8 ) ) . substr( $key, -4 );
	}
}
