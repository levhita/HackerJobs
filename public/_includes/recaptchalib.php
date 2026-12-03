<?php
/*
 * reCAPTCHA v2 ("I'm not a robot" checkbox) helpers.
 *
 * Google shut down reCAPTCHA v1 on 2018-03-31, so the old library
 * (api.recaptcha.net / api-verify.recaptcha.net) no longer works.
 *    - Widget documentation: https://developers.google.com/recaptcha/docs/display
 *    - Server verification:  https://developers.google.com/recaptcha/docs/verify
 *    - Get keys (choose "reCAPTCHA v2" -> "I'm not a robot" Checkbox):
 *          https://www.google.com/recaptcha/admin
 */

define("RECAPTCHA_API_JS", "https://www.google.com/recaptcha/api.js");
define("RECAPTCHA_VERIFY_URL", "https://www.google.com/recaptcha/api/siteverify");

/**
 * Submits an HTTP POST to the reCAPTCHA verification endpoint
 * @param string $url
 * @param array $data
 * @return string|false response body
 */
function _recaptcha_http_post($url, $data)
{
	$body = http_build_query($data, '', '&');

	if (function_exists('curl_init'))
	{
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_TIMEOUT, 10);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/x-www-form-urlencoded'));
		$response = curl_exec($ch);
		curl_close($ch);
		return $response;
	}

	$context = stream_context_create(array(
		'http' => array(
			'method' => 'POST',
			'header' => "Content-Type: application/x-www-form-urlencoded\r\n" .
			            "Content-Length: " . strlen($body) . "\r\n",
			'content' => $body,
			'timeout' => 10
		)
	));
	return @file_get_contents($url, false, $context);
}

/**
 * Gets the HTML for the reCAPTCHA v2 checkbox widget, to be embedded
 * within the HTML form. The widget adds a "g-recaptcha-response" field
 * to the form when the user solves it.
 * @param string $pubkey The site key for reCAPTCHA
 * @return string - The HTML to be embedded in the user's form.
 */
function recaptcha_get_html($pubkey)
{
	if ($pubkey == null || $pubkey == '') {
		die ("To use reCAPTCHA you must get an API key from <a href='https://www.google.com/recaptcha/admin'>https://www.google.com/recaptcha/admin</a>");
	}

	return '<script type="text/javascript" src="' . RECAPTCHA_API_JS . '" async defer></script>' . "\r\n" .
	       '<div class="g-recaptcha" data-sitekey="' . htmlspecialchars($pubkey, ENT_QUOTES) . '"></div>';
}

/**
 * A ReCaptchaResponse is returned from recaptcha_check_answer()
 */
class ReCaptchaResponse {
	var $is_valid;
	var $error;
}

/**
 * Verifies the user's answer with the reCAPTCHA siteverify API
 * @param string $privkey The secret key for reCAPTCHA
 * @param string $remoteip The user's IP address (optional)
 * @param string $response The value of the "g-recaptcha-response" form field
 * @return ReCaptchaResponse
 */
function recaptcha_check_answer($privkey, $remoteip, $response)
{
	if ($privkey == null || $privkey == '') {
		die ("To use reCAPTCHA you must get an API key from <a href='https://www.google.com/recaptcha/admin'>https://www.google.com/recaptcha/admin</a>");
	}

	$recaptcha_response = new ReCaptchaResponse();
	$recaptcha_response->is_valid = false;

	// discard submissions without an answer
	if ($response == null || strlen($response) == 0) {
		$recaptcha_response->error = 'missing-input-response';
		return $recaptcha_response;
	}

	$params = array(
		'secret' => $privkey,
		'response' => $response
	);
	if ($remoteip != null && $remoteip != '') {
		$params['remoteip'] = $remoteip;
	}

	$body = _recaptcha_http_post(RECAPTCHA_VERIFY_URL, $params);
	if ($body === false || $body === '') {
		$recaptcha_response->error = 'recaptcha-not-reachable';
		return $recaptcha_response;
	}

	$answer = json_decode($body, true);
	if (is_array($answer) && isset($answer['success']) && $answer['success'] === true) {
		$recaptcha_response->is_valid = true;
	}
	else if (is_array($answer) && !empty($answer['error-codes'])) {
		$recaptcha_response->error = implode(',', $answer['error-codes']);
	}
	else {
		$recaptcha_response->error = 'invalid-response';
	}
	return $recaptcha_response;
}

?>