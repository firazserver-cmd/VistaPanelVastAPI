<?php
/*Vista Panel Vast API Library Version : 4 by Firaz Hosting(Owned By Firaz Server)
Owner of this project: @firazserver-cmd

Content: application/x-www-form-urlencoded 


This API Library is maintained & created by Firaz Hosting(@firazserver-cmd)
Class Name: VistaPanelVastAPI


More Information Of This : vistapanelvastapi.firazhosting.it.eu.org

Documentation: vistapanelvastapi.firazhosting.it.eu.org

Email: firazhosting@gmail.com 
[Firaz Hosting Owned By Firaz Server]


*/
error_reporting(E_ERROR | E_PARSE);
if (!function_exists('str_contains')) {
	function str_contains($haystack, $needle) {
		return '' === $needle || strpos($haystack, $needle) !== false;
	}
}

if (!function_exists('str_ends_with')) {
	function str_ends_with(string $haystack, string $needle) {
		$needle_len = strlen($needle);
		return $needle_len === 0 || 0 === substr_compare($haystack, $needle, - $needle_len);
	}
}

class VistaPanelVastApi {
	private $cpanelUrl = "https://cpanel.byethost.com";
	private $loggedIn = false;
	private $vistapanelSession = "";
	private $vistapanelSessionName = "PHPSESSID";
	private $accountUsername = "";
	private $cookie = "";

	private function getLineWithString($content, $str) {
		$lines = explode("\n", $content);
		foreach ($lines as $line) {
			if (str_contains($line, $str)) {
				return $line;
			}
		}
		return -1;
	}

	private function simpleCurl(
		$url = "",
		$post = false,
		$postfields = [],
		$header = false,
		$httpheader = [],
		$followlocation = false
	) {
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		if ($post) {
			curl_setopt($ch, CURLOPT_POST, 1);

			// Send as application/x-www-form-urlencoded instead of multipart/form-data
			if (is_array($postfields)) {
				$postfields = http_build_query($postfields, '', '&', PHP_QUERY_RFC1738);
			}
			curl_setopt($ch, CURLOPT_POSTFIELDS, $postfields);

			// Add the Content-Type header only if the caller hasn't set one
			$hasContentType = false;
			foreach ($httpheader as $h) {
				if (stripos($h, 'Content-Type:') === 0) {
					$hasContentType = true;
					break;
				}
			}
			if (!$hasContentType) {
				$httpheader[] = "Content-Type: application/x-www-form-urlencoded";
			}
		}
		if ($header) {
			curl_setopt($ch, CURLOPT_HEADER, true);
		}
		curl_setopt($ch, CURLOPT_HTTPHEADER, $httpheader);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
		curl_setopt(
			$ch,
			CURLOPT_USERAGENT,
			"Mozilla/5.0 (Windows; U; Windows NT 5.1; en-US; rv:1.8.1.13) Gecko/20080311 Firefox/2.0.0.13"
		);
		if ($followlocation) {
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		}
		$result = curl_exec($ch);
		$resultUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
		curl_close($ch);


		if (str_contains($resultUrl, $this->cpanelUrl . "/panel/indexpl.php?option=error")) {

			$dom = new DOMDocument();
			libxml_use_internal_errors(true);
			$dom->loadHTML($result);
			$xpath = new DOMXPath($dom);


			$alertMessageNodes = $xpath->query('//div[contains(@class, "alert-message")]');
			if ($alertMessageNodes->length > 0) {
				$errorMessage = trim($alertMessageNodes[0]->textContent);
				throw new Exception($errorMessage);
			}
		}

		return $result;
	}

	private function checkCpanelUrl() {
		if (empty($this->cpanelUrl)) {
			throw new Exception("Please set cpanelUrl first.");
		}
		if (substr($this->cpanelUrl, -1) == "/") {
			$this->cpanelUrl = substr_replace($this->cpanelUrl, "", -1);
		}
		return true;
	}

	private function IsUserLogin() {
		$this->checkCpanelUrl();
		if (!$this->loggedIn) {
			throw new Exception("Not logged in.");
		}
		return true;
	}

	private function checkForEmptyParams($params) {
		foreach ($params as $index => $parameter) {
			if (empty($parameter)) {
				throw new Exception($index . " is required.");
			}
		}
	}

	private function getToken() {
		$this->IsUserLogin();
		$homepage = $this->simpleCurl($this->cpanelUrl . "/panel/indexpl.php", false, [], false, [$this->cookie]);

		// Preferred: read ttt=<digits> straight from the page (works for the
		// JSON menu data as well as normal links, where & is written as &amp;)
		if (preg_match('/(?:&amp;|[?&])ttt=(\d+)/', $homepage, $m)) {
			return $m[1];
		}

		// Fallback: the old way (JSON line of the Addon Domains menu item)
		$json = $this->getLineWithString($homepage, "/panel\/indexpl.php?option=domains&ttt=");
		$json = substr_replace($json, "", -1);
		$json = json_decode($json, true);
		$url = $json["url"];

		// Returned as a string on purpose: a 19-digit token can overflow an int
		return filter_var($url, FILTER_SANITIZE_NUMBER_INT);
	}

	private function getTableElements($url = "", $id = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("url"));
		$html = $this->simpleCurl($url, false, [], false, [$this->cookie,]);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);
		libxml_clear_errors();
		if (empty($id)) {
			$header = $dom->getElementsByTagName("th");
			$detail = $dom->getElementsByTagName("td");
		} else {
			$header = $dom->getElementById($id)->getElementsByTagName("th");
			$detail = $dom->getElementById($id)->getElementsByTagName("td");
		}
		foreach ($header as $nodeHeader) {
			$aDataTableHeaderHTML[] = trim($nodeHeader->textContent);
		}
		$i = 0;
		$j = 0;
		foreach ($detail as $sNodeDetail) {
			$aDataTableDetailHTML[$j][] = trim($sNodeDetail->textContent);
			$i = $i + 1;
			$j = $i % count($aDataTableHeaderHTML) == 0 ? $j + 1 : $j;
		}
		for ($i = 0; $i < count($aDataTableDetailHTML); $i++) {
			for ($j = 0; $j < count($aDataTableHeaderHTML); $j++) {
				$aTempData[$i][$aDataTableHeaderHTML[$j]] =
					$aDataTableDetailHTML[$i][$j];
			}
		}
		return $aTempData;
	}

	/* =====================================================================
	 * DASHBOARD HELPERS (new) - used by AccountDetails(),
	 * GetAccountStatistics() and FetchServerIP()
	 * ===================================================================== */

	/**
	 * Collapses all whitespace (including non-breaking spaces) and trims.
	 */
	private function cleanText($text) {
		$text = (string) $text;
		$clean = preg_replace('/[\s\x{00A0}]+/u', ' ', $text);
		if ($clean === null) {
			// Text was not valid UTF-8, fall back to a plain whitespace clean
			$clean = preg_replace('/\s+/', ' ', $text);
		}
		return trim($clean);
	}

	/**
	 * Downloads the dashboard page once so that several parsers can share it.
	 */
	private function fetchDashboard() {
		$this->IsUserLogin();

		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php",
					false,
					[],
					false,
					[$this->cookie],
					true
				);

		if (empty($html)) {
			throw new Exception("Unable to retrieve dashboard page.");
		}

		return $html;
	}

	/**
	 * Parses HTML and returns a DOMXPath object for it.
	 */
	private function createXPath($html) {
		libxml_use_internal_errors(true);

		$dom = new DOMDocument();

		if (!@$dom->loadHTML($html)) {
			libxml_clear_errors();
			throw new Exception("Unable to parse dashboard page.");
		}

		libxml_clear_errors();

		return new DOMXPath($dom);
	}

	/**
	 * Returns the next element sibling of a node (skips text/whitespace nodes).
	 */
	private function nextElementSibling($node) {
		$next = $node->nextSibling;
		while ($next !== null && $next->nodeType !== XML_ELEMENT_NODE) {
			$next = $next->nextSibling;
		}
		return $next;
	}

	/**
	 * Returns the first valid IPv4/IPv6 address found inside a text, or null.
	 */
	private function findIpInText($text) {
		$pattern = '/\b(?:\d{1,3}\.){3}\d{1,3}\b|(?:[0-9a-f]{0,4}:){2,7}[0-9a-f]{0,4}/i';

		if (preg_match_all($pattern, (string) $text, $matches)) {
			foreach ($matches[0] as $candidate) {
				if ($candidate !== "::" && filter_var($candidate, FILTER_VALIDATE_IP)) {
					return $candidate;
				}
			}
		}

		return null;
	}

	/**
	 * Reads one Jupiter dashboard card (General Information = #jpGeneralInfo,
	 * Statistics = #jpStats). Each line is:
	 *   <div class="jp-info-row">
	 *     <div class="jp-info-label">Label</div>
	 *     <div class="jp-info-value">Value</div>
	 *   </div>
	 *
	 * @return array|null  label => value pairs, or null if the card does not exist
	 */
	private function parseInfoCard(DOMXPath $xpath, $cardId) {
		$card = $xpath->query('//*[@id="' . $cardId . '"]')->item(0);

		if (!$card) {
			return null;
		}

		$data = [];

		foreach ($xpath->query('.//*[contains(@class,"jp-info-row")]', $card) as $row) {
			$label = $xpath->query('.//*[contains(@class,"jp-info-label")]', $row)->item(0);
			$value = $xpath->query('.//*[contains(@class,"jp-info-value")]', $row)->item(0);

			if (!$label || !$value) {
				continue;
			}

			$key = trim(rtrim($this->cleanText($label->textContent), ':'));
			$val = $this->cleanText($value->textContent);

			if ($key === '' || $val === '') {
				continue;
			}

			// Keep the first value if the same label appears twice
			if (!isset($data[$key])) {
				$data[$key] = $val;
			}
		}

		return $data;
	}

	/**
	 * Reads the "General Information" card of the dashboard
	 * (falls back to the older table layout with an "Account Details" heading).
	 *
	 * @return array e.g. ["Account Username" => "...", "Home Directory" => "/home/..."]
	 */
	private function parseGeneralInformation(DOMXPath $xpath) {

		// ---- Current (Jupiter) layout: <section id="jpGeneralInfo"> ----
		$card = $this->parseInfoCard($xpath, 'jpGeneralInfo');
		if (!empty($card)) {
			return $card;
		}

		// ---- Older table based layout (fallback) ----
		$panel = null;

		// Try the new heading first, then the old one
		foreach (["General Information", "Account Details"] as $title) {
			$heading = $xpath->query(
						   '//div[contains(@class,"panel-heading") and contains(normalize-space(.),"' . $title . '")]'
					   );

			if ($heading->length > 0) {
				$panel = $heading->item(0)->parentNode;
				break;
			}
		}

		if ($panel === null) {
			throw new Exception("General Information section was not found.");
		}

		// Every table in the panel, except the statistics table
		$tables = $xpath->query('.//table[not(@id="stats")]', $panel);

		if ($tables->length === 0) {
			throw new Exception("General Information table was not found.");
		}

		$details = [];

		foreach ($tables as $table) {
			$rows = $xpath->query('.//tr', $table);

			foreach ($rows as $row) {
				$cells = $xpath->query('./td', $row);

				if ($cells->length < 2) {
					continue;
				}

				$key = $this->cleanText($cells->item(0)->textContent);
				$value = $this->cleanText($cells->item(1)->textContent);

				if ($key === '' || $value === '') {
					continue;
				}

				$key = trim(rtrim($key, ':'));

				// Keep the first value if the same key appears twice
				if (!isset($details[$key])) {
					$details[$key] = $value;
				}
			}
		}

		// Home Directory is sometimes inside a longer cell, extract it cleanly
		$homeDirectory = $xpath->query(
							 './/td[contains(normalize-space(.),"Home Directory:")]',
							 $panel
						 );

		if ($homeDirectory->length > 0) {
			$text = $homeDirectory->item(0)->textContent;

			if (preg_match(
						'/Home Directory:\s*(\/[^\s]+)/',
						preg_replace('/\s+/', ' ', $text),
						$match
					)) {
				$details["Home Directory"] = $match[1];
			}
		}

		return $details;
	}

	/**
	 * Reads the statistics table (id="stats") and returns raw key => value pairs.
	 * Keys keep their trailing colon, e.g. "Bandwidth used:" (same as before).
	 */
	private function tableToArray($html) {
		$xpath = $this->createXPath($html);

		// Main case: element with id="stats"
		$table = $xpath->query('//*[@id="stats"]')->item(0);

		// Fallback: first table inside a panel headed "Statistics"
		if (!$table) {
			$table = $xpath->query(
						 '//div[contains(@class,"panel-heading") and contains(normalize-space(.),"Statistics")]/parent::*//table'
					 )->item(0);
		}

		if (!$table) {
			throw new Exception("Statistics table was not found.");
		}

		$data = [];

		foreach ($xpath->query('.//tr', $table) as $row) {
			$cols = $xpath->query('./td', $row);

			if ($cols->length === 2) {
				$key = trim($cols->item(0)->nodeValue);
				$value = trim($cols->item(1)->nodeValue);
				$data[$key] = $value;
			}
		}

		if (empty($data)) {
			throw new Exception("Unable to extract account statistics.");
		}

		return $data;
	}

	/**
	 * Reads statistics from dashboard HTML and applies the same value
	 * clean-up that GetAccountStatistics() always had.
	 */
	private function parseStatistics($html) {

		// ---- Current (Jupiter) layout: <section id="jpStats"> ----
		$card = $this->parseInfoCard($this->createXPath($html), 'jpStats');
		if (!empty($card)) {
			$stats = [];
			foreach ($card as $key => $value) {
				// Keep the trailing colon on keys, same as the older format
				$stats[$key . ":"] = $value;
			}
			return $stats;
		}

		// ---- Older table based layout (fallback, with its old value clean-up) ----
		$stats = $this->tableToArray($html);

		// Same clean-up as before, but only for keys that exist
		if (isset($stats["MySQL Databases:"])) {
			$stats["MySQL Databases:"] = substr($stats["MySQL Databases:"], 0, -1);
		}
		if (isset($stats["Parked Domains:"])) {
			$stats["Parked Domains:"] = substr($stats["Parked Domains:"], 0, -1);
		}
		if (isset($stats["Bandwidth used:"])) {
			$stats["Bandwidth used:"] = preg_replace('/MB\\n.{1,50}/i', 'MB', $stats["Bandwidth used:"]);
		}

		$decoded = json_decode(
					   preg_replace('/\\\n.{1,20}",/i', '",', json_encode($stats)),
					   true
				   );

		return is_array($decoded) ? $decoded : $stats;
	}

	/**
	 * Looks for the server IP anywhere on the dashboard.
	 * Returns the IP string, or null if it could not be found.
	 *
	 * Order of attempts:
	 *  1) a label cell/element ("Server IP", then "Shared IP", then "IP Address")
	 *     with the IP in the same element or in the element next to it
	 *  2) a JavaScript/JSON style value, e.g. "server_ip": "1.2.3.4"
	 *  3) plain text search on the page with tags removed
	 */
	private function extractServerIp(DOMXPath $xpath, $html) {

		// ---- 1) Label based search in the DOM ----
		$labelPatterns = [
							 '/server\s*ip/i',
							 '/shared\s*ip/i',
							 '/\bip\s*address\b/i',
						 ];

		// Skip labels that describe the visitor's IP, not the server's
		$exclude = '/(your|client|visitor|current|remote|login)\s*(ip|address)/i';

		$nodes = $xpath->query('//td|//th|//dt|//dd|//label|//b|//strong|//span|//li|//p|//div[not(*)]');

		foreach ($labelPatterns as $pattern) {
			foreach ($nodes as $node) {
				$text = $this->cleanText($node->textContent);

				if ($text === '' || strlen($text) > 120) {
					continue;
				}
				if (!preg_match($pattern, $text) || preg_match($exclude, $text)) {
					continue;
				}

				// a) IP is in the same element ("Server IP: 1.2.3.4")
				$ip = $this->findIpInText($text);
				if ($ip !== null) {
					return $ip;
				}

				// b) IP is in the next element (label cell -> value cell)
				$next = $this->nextElementSibling($node);
				if ($next !== null) {
					$ip = $this->findIpInText($next->textContent);
					if ($ip !== null) {
						return $ip;
					}
				}

				// c) label is wrapped (e.g. <td><b>Server IP</b></td><td>1.2.3.4</td>)
				if ($node->parentNode !== null) {
					$next = $this->nextElementSibling($node->parentNode);
					if ($next !== null) {
						$ip = $this->findIpInText($next->textContent);
						if ($ip !== null) {
							return $ip;
						}
					}
				}
			}
		}

		// ---- 2) JavaScript / JSON style value ----
		if (preg_match(
					'/["\']?server[_\s-]*ip(?:[_\s-]*address)?["\']?\s*[:=]\s*["\']([0-9a-f\.:]{7,45})["\']/i',
					$html,
					$m
				)) {
			if (filter_var($m[1], FILTER_VALIDATE_IP)) {
				return $m[1];
			}
		}

		// ---- 3) Plain text search ----
		$plain = $this->cleanText(
					 html_entity_decode(
						 preg_replace('/<[^>]+>/', ' ', $html),
						 ENT_QUOTES | ENT_HTML5,
						 "UTF-8"
					 )
				 );

		if (preg_match(
					'/(?:server|shared)\s*ip(?:\s*address)?\s*:?\s*([0-9a-f\.:]{7,45})/i',
					$plain,
					$m
				)) {
			if (filter_var($m[1], FILTER_VALIDATE_IP)) {
				return $m[1];
			}
		}

		return null;
	}

	public function setCpanelUrl($url = "") {
		$this->checkForEmptyParams(compact("url"));
		$this->cpanelUrl = $url;
		return true;
	}

	public function FirstTimeLogin($username = "", $password = "", $theme = "PaperLantern", $action = "") {
		$this->checkCpanelUrl();
		$this->checkForEmptyParams(compact("username", "password", "action"));

		$action = strtolower(trim($action));

		if ($action !== "approve" && $action !== "disapprove") {
			throw new Exception("Invalid action. Use approve or disapprove.");
		}

		$login = $this->simpleCurl(
					 $this->cpanelUrl . "/login.php",
					 true,
					 [
						 "uname" => $username,
						 "passwd" => $password,
						 "theme" => $theme,
						 "seeesurf" => "567811917014474432",
					 ],
					 true,
					 [],
					 true
				 );

		preg_match_all("/^Set-Cookie:\s*([^;]*)/mi", $login, $matches);

		$cookies = [];

		foreach ($matches[1] as $item) {
			parse_str($item, $cookie);
			$cookies = array_merge($cookies, $cookie);
		}

		if ($this->loggedIn === true) {
			throw new Exception("You are already logged in.");
		}

		if (empty($cookies[$this->vistapanelSessionName])) {
			throw new Exception("Unable to login.");
		}

		if (str_contains($login, "panel/index_pl_sus.php")) {
			throw new Exception("Your account is suspended.");
		}

		if (!str_contains($login, "document.location.href = 'panel/indexpl.php")) {
			throw new Exception("Invalid login credentials.");
		}

		$this->loggedIn = true;
		$this->accountUsername = $username;
		$this->vistapanelSession = $cookies[$this->vistapanelSessionName];

		$this->cookie =
			"Cookie: " .
			$this->vistapanelSessionName .
			"=" .
			$this->vistapanelSession;

		$notice = $this->simpleCurl(
					  $this->cpanelUrl . "/panel/indexpl.php",
					  false,
					  [],
					  false,
					  [$this->cookie]
				  );

		if ($action === "approve") {
			$this->simpleCurl(
				$this->cpanelUrl . "/panel/approve.php",
				true,
				["submit" => true],
				false,
				[$this->cookie]
			);
		}
		elseif($action === "disapprove") {
			$this->simpleCurl(
				$this->cpanelUrl . "/panel/disapprove.php",
				true,
				["submit" => false],
				false,
				[$this->cookie]
			);
		}

		$this->Logout();

		return true;
	}

	public function login($username = "", $password = "", $theme = "PaperLantern") {
		$this->checkCpanelUrl();
		$this->checkForEmptyParams(compact("username", "password"));
		$login = $this->simpleCurl(
					 $this->cpanelUrl . "/login.php",
					 true,
					 [
						 "uname" => $username,
						 "passwd" => $password,
						 "theme" => $theme,
						 "seeesurf" => "567811917014474432",
					 ],
					 true,
					 [],
					 true
				 );
		preg_match_all("/^Set-Cookie:\s*([^;]*)/mi", $login, $matches);
		$cookies = [];
		foreach ($matches[1] as $item) {
			parse_str($item, $cookie);
			$cookies = array_merge($cookies, $cookie);
		}
		if ($this->loggedIn === true) {
			throw new Exception("You are already logged in.");
		}
		if (empty($cookies[$this->vistapanelSessionName])) {
			throw new Exception("Unable to login.");
		}
		if (str_contains($login, "panel/index_pl_sus.php")) {
			throw new Exception("Your account is suspended.");
		}
		if (!str_contains($login, "document.location.href = 'panel/indexpl.php")) {
			throw new Exception("Invalid login credentials.");
		}
		$this->loggedIn = true;
		$this->accountUsername = $username;
		$this->vistapanelSession = $cookies[$this->vistapanelSessionName];
		$this->cookie = "Cookie: " . $this->vistapanelSessionName . "=" . $this->vistapanelSession;
		$notice = $this->simpleCurl($this->cpanelUrl . "/panel/indexpl.php", false, [], false, [$this->cookie]);
		if (str_contains($notice, "Please click 'I Approve' below to allow us.")) {
			throw new Exception("Please approve or disapprove notifications first.");
		}
		return true;
	}

	public function setSession($session = "", $username = "") {
		$this->checkForEmptyParams(compact("session", "username"));

		$this->vistapanelSession = $session;
		$this->accountUsername = $username;
		$this->cookie = "Cookie: " . $this->vistapanelSessionName . "=" . $this->vistapanelSession;

		if (!$this->loggedIn) {
			$this->loggedIn = true;
		}

		return true;
	}

	/**
	 * UPDATED: returns General Information AND Statistics.
	 *
	 * Default (flat) - same format as before, one array of key => value:
	 *   ["Account Username" => "...", "Home Directory" => "/home/...",
	 *    "Server IP" => "...", "Disk Space Used" => "...", "Bandwidth used" => "...", ...]
	 *
	 * AccountDetails(false) returns them grouped instead:
	 *   [
	 *     "General Information" => [...],
	 *     "Statistics"          => [...]
	 *   ]
	 *
	 * Statistics keys are returned without the trailing colon here.
	 * If a key exists in both parts, the General Information value is kept.
	 *
	 * If the dashboard already shows the server IP in General Information it is
	 * returned exactly as shown. If it is shown somewhere else on the dashboard,
	 * it is added to General Information as "Server IP".
	 */
	public function AccountDetails($flat = true) {
		$html = $this->fetchDashboard();
		$xpath = $this->createXPath($html);

		// ---- General Information ----
		$general = $this->parseGeneralInformation($xpath);

		if (empty($general)) {
			throw new Exception("Unable to extract account details.");
		}

		// Add Server IP only if General Information does not already contain an IP key
		$hasIp = false;
		foreach (array_keys($general) as $key) {
			if (preg_match('/\bIP\b/i', $key)) {
				$hasIp = true;
				break;
			}
		}
		if (!$hasIp) {
			$serverIp = $this->extractServerIp($xpath, $html);
			if ($serverIp !== null) {
				$general["Server IP"] = $serverIp;
			}
		}

		// ---- Statistics (best effort, an unreadable table gives an empty array) ----
		$statistics = [];
		try {
			foreach ($this->parseStatistics($html) as $key => $value) {
				$statistics[trim(rtrim($key, ':'))] = $value;
			}
		} catch (Exception $e) {
			$statistics = [];
		}

		if ($flat) {
			// General keys win if the same key exists in both
			return array_merge($statistics, $general);
		}

		return [
				   "General Information" => $general,
				   "Statistics" => $statistics,
			   ];
	}

	/**
	 * DEBUG helper: returns the raw dashboard HTML exactly as the library
	 * receives it after login. Use it to check what the parsers are reading:
	 *   $vp->login($user, $pass);
	 *   file_put_contents('dashboard.html', $vp->GetDashboardHtml());
	 */
	public function GetDashboardHtml() {
		return $this->fetchDashboard();
	}

	/**
	 * NEW: returns the server IP address shown in the panel (string).
	 * Throws an Exception if it cannot be found.
	 */
	public function FetchServerIP() {
		$html = $this->fetchDashboard();
		$xpath = $this->createXPath($html);

		$ip = $this->extractServerIp($xpath, $html);

		if ($ip === null) {
			throw new Exception("Server IP address was not found on the dashboard.");
		}

		return $ip;
	}

	public function ListDomainForParkedDomain() {
		$this->IsUserLogin();

		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=parked",
					false,
					[],
					false,
					[$this->cookie],
					true
				);

		if (empty($html)) {
			throw new Exception("Unable to retrieve parked domains page.");
		}

		libxml_use_internal_errors(true);

		$dom = new DOMDocument();

		if (!@$dom->loadHTML($html)) {
			libxml_clear_errors();
			throw new Exception("Unable to parse parked domains page.");
		}

		libxml_clear_errors();

		$xpath = new DOMXPath($dom);

		$select = $xpath->query('//select[@name="domain_selector"]');

		if ($select->length === 0) {
			throw new Exception(
				"domain_selector was not found on the VistaPanel parked domains page."
			);
		}

		$domains = [];

		$options = $select->item(0)->getElementsByTagName("option");

		foreach ($options as $option) {
			$domain = trim(
						  preg_replace('/\s+/', ' ', $option->textContent)
					  );

			if ($domain === "") {
				continue;
			}

			$domains[] = $domain;
		}

		return $domains;
	}

	public function ListDomainForSubdomain() {
		$this->IsUserLogin();

		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=subdomains&ttt=" . $this->getToken(),
					false,
					[],
					false,
					[$this->cookie],
					true
				);

		if (empty($html)) {
			throw new Exception("Unable to retrieve subdomains page.");
		}

		libxml_use_internal_errors(true);

		$dom = new DOMDocument();

		if (!@$dom->loadHTML($html)) {
			libxml_clear_errors();
			throw new Exception("Unable to parse subdomains page.");
		}

		libxml_clear_errors();

		$xpath = new DOMXPath($dom);

		$select = $xpath->query('//select[@name="domain_selector"]');

		if ($select->length === 0) {
			throw new Exception(
				"domain_selector was not found on the VistaPanel subdomains page."
			);
		}

		$domains = [];

		$options = $select->item(0)->getElementsByTagName("option");

		foreach ($options as $option) {
			$domain = trim(
						  preg_replace('/\s+/', ' ', $option->textContent)
					  );

			if ($domain === "") {
				continue;
			}

			$domains[] = $domain;
		}

		return $domains;
	}

	public function ApproveNotification() {
		$this->IsUserLogin();

		$result = $this->simpleCurl(
					  $this->cpanelUrl . "/panel/approve.php",
					  true,
					  [],
					  true,
					  [$this->cookie],
					  true
				  );

		if (str_contains($result, "Please click 'I Approve' below")) {
			throw new Exception("Notification approval was not accepted.");
		}

		return true;
	}

	public function DisapproveNotification() {
		$this->IsUserLogin();

		$result = $this->simpleCurl(
					  $this->cpanelUrl . "/panel/disapprove.php",
					  true,
					  [],
					  true,
					  [$this->cookie],
					  true
				  );

		if (str_contains($result, "Please click 'I Approve' below")) {
			throw new Exception("Notification disapproval was not accepted.");
		}

		return true;
	}

	public function createDatabase($dbname = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("dbname"));
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/indexpl.php?option=mysql&cmd=create",
			true,
			["db" => $dbname],
			false,
			[$this->cookie]
		);
		return true;
	}

	public function ListDatabases() {
		$databases = [];
		$aDataTableDetailHTML = $this->getTableElements($this->cpanelUrl . "/panel/indexpl.php?option=pma");
		foreach ($aDataTableDetailHTML as $database) {
			$databases[] = str_replace($this->accountUsername . "_", "", array_shift($database));
		}
		return $databases;
	}

	public function deleteDatabase($database = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("database"));
		if (!in_array($database, $this->ListDatabases())) {
			throw new Exception("The database " . $database . " doesn't exist.");
		}
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/indexpl.php?option=mysql&cmd=remove",
			true,
			[
				"toremove" => $this->accountUsername . "_" . $database,
				"Submit2" => "Remove Database",
			],
			false,
			[$this->cookie]
		);
		return true;
	}

	public function getPhpmyadminLink($database = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("database"));

		if (!in_array($database, $this->ListDatabases(), true)) {
			throw new Exception("The database " . $database . " doesn't exist.");
		}

		$fullDatabase = $this->accountUsername . "_" . $database;

		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=pma",
					false,
					[],
					false,
					[$this->cookie]
				);

		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);
		libxml_clear_errors();

		$links = $dom->getElementsByTagName("a");

		foreach ($links as $link) {
			$href = $link->getAttribute("href");

			if (str_contains($href, "&db=" . $fullDatabase)) {
				return $href;
			}
		}

		throw new Exception("phpMyAdmin link for database " . $fullDatabase . " was not found.");
	}

	public function listDomains($option = "all") {
		$this->IsUserLogin();
		switch ($option) {
		case "sub":
			$option = "subdomains";
			$id = "subdomaintbl";
			break;
		case "parked":
			$option = "parked";
			$id = "parkeddomaintbl";
			break;
		case "addon":
			$option = "domains";
			$id = "subdomaintbl";
			break;
		default:
			$option = "ssl";
			$id = "sql_db_tbl";
			break;
		}
		$domains = [];
		$aDataTableDetailHTML = $this->getTableElements(
									$this->cpanelUrl . "/panel/indexpl.php?option={$option}&ttt=" . $this->getToken(), $id
								);
		foreach ($aDataTableDetailHTML as $domain) {
			$domains[] = array_shift($domain);
		}
		return $domains;
	}

	public function createRedirect($domainname = "", $target = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname", "target"));
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/indexpl.php?option=redirect_add",
			true,
			[
				"domain_name" => $domainname,
				"redirect_url" => $target,
			],
			false,
			[$this->cookie],
			true
		);
		return true;
	}

	public function deleteRedirect($domainname = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/indexpl.php?option=redirect_rem&domain=" . $domainname . "&redirect_url=http://",
			true,
			[],
			false,
			[$this->cookie]
		);
		return true;
	}

	public function showRedirect($domainname = "") {
		/* Returns the URL that has been set for an redirect. */
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));

		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=redirect_configure",
					true,
					["domain_name" => $domainname],
					false,
					[$this->cookie]
				);


		$xpath = '//*[@id="content"]/div/div[1]/table/tbody/tr[2]/td[1]/b[2]';
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);

		$domxpath = new DOMXPath($dom);

		$values = $domxpath->query($xpath);
		return $values->item(0)->nodeValue;
	}

	public function getPrivateKey($domainname = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=sslconfigure&domain_name=" . $domainname,
					false,
					[],
					false,
					[$this->cookie]
				);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);

		$xpath = new DOMXPath($dom);

		$privatekeys = $xpath->query("//textarea[@name='key']");
		return $privatekeys->item(0)->nodeValue;
	}

	public function getCertificate($domainname = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=sslconfigure&domain_name=" . $domainname,
					false,
					[],
					false,
					[$this->cookie]
				);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);

		$xpath = new DOMXPath($dom);

		$certificates = $xpath->query("//textarea[@name='cert']");
		return $certificates->item(0)->nodeValue;
	}

	public function uploadPrivateKey($domainname = "", $key = "", $csr = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname", "key"));

		$postData = [
						"domain_name" => $domainname,
						"key" => $key
					];

		if (trim($csr) !== "") {
			$postData["csr"] = $csr;
		}

		$this->simpleCurl(
			$this->cpanelUrl . "/panel/modules-new/sslconfigure/uploadkey.php",
			true,
			$postData,
			false,
			[$this->cookie]
		);

		return true;
	}

	public function uploadCertificate($domainname = "", $cert = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname", "cert"));
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/modules-new/sslconfigure/uploadcert.php",
			true,
			[
				"domain_name" => $domainname,
				"cert" => $cert,
			],
			false,
			[$this->cookie]
		);
		return true;
	}

	public function deleteCertificate($domainname = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));
		$this->simpleCurl(
			$this->cpanelUrl .
			"/panel/modules-new/sslconfigure/deletecert.php" .
			"?domain_name=" .
			$domainname .
			"&username=" .
			$this->accountUsername,
			false,
			[],
			false,
			[$this->cookie]
		);
		return true;
	}

	/**
	 * Makes a relative URL absolute, based on the panel URL.
	 */
	private function makeAbsoluteUrl($url) {
		$url = trim(html_entity_decode(str_replace('\\/', '/', $url), ENT_QUOTES | ENT_HTML5, "UTF-8"));

		if (preg_match('~^https?://~i', $url)) {
			return $url;
		}
		if (substr($url, 0, 2) === "//") {
			return "https:" . $url;
		}

		$parts = parse_url($this->cpanelUrl);
		$base = $parts["scheme"] . "://" . $parts["host"] . (isset($parts["port"]) ? ":" . $parts["port"] : "");

		if (substr($url, 0, 1) === "/") {
			return $base . $url;
		}
		return $base . "/panel/" . $url;
	}

	/**
	 * Requests one panel URL like a browser would and returns the raw response
	 * (headers + body). Redirects are NOT followed, so every hop can be read.
	 * The session cookie is only ever sent to the panel itself.
	 */
	private function panelRequest($url) {
		$response = $this->simpleCurl(
						$url,
						false,
						[],
						true,
						[
							$this->cookie,
							// Browser-like headers, in case the panel only redirects real browsers
							"Referer: " . $this->cpanelUrl . "/panel/indexpl.php",
							"Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8",
							"Accept-Language: en-US,en;q=0.9",
							"User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
						],
						false
					);

		if (empty($response)) {
			throw new Exception("Unable to retrieve the Softaculous page.");
		}

		return $response;
	}

	/**
	 * Finds where a response sends the browser next. Looks at, in this order:
	 *  1) the Location header
	 *  2) a meta refresh / JavaScript redirect (location = ..., window.open(...))
	 *  3) an iframe
	 *  4) any Softaculous URL in the page
	 * Returns an absolute URL, or null if the response does not redirect.
	 */
	private function extractRedirectTarget($response) {

		// ---- 1) Location header ----
		if (preg_match('/^Location:[ \t]*(\S+)/mi', $response, $match)) {
			return $this->makeAbsoluteUrl($match[1]);
		}

		// JSON/JS often writes slashes as \/ - normalise them before searching
		$body = str_replace('\\/', '/', $response);

		// ---- 2) meta refresh / JavaScript redirect ----
		$redirectPatterns = [
								'~<meta[^>]+http-equiv=["\']?refresh["\']?[^>]*content=["\'][^"\']*url=\s*["\']?([^"\'>\s]+)~i',
								'~\blocation(?:\.href)?\s*=\s*["\']([^"\']+)["\']~i',
								'~location\.(?:replace|assign)\(\s*["\']([^"\']+)["\']~i',
								'~window\.open\(\s*["\']([^"\']+)["\']~i',
							];

		foreach ($redirectPatterns as $pattern) {
			if (preg_match($pattern, $body, $match)) {
				return $this->makeAbsoluteUrl($match[1]);
			}
		}

		// ---- 3) iframe ----
		if (preg_match('~<iframe[^>]+src=["\']([^"\']+)["\']~i', $body, $match)) {
			return $this->makeAbsoluteUrl($match[1]);
		}

		// ---- 4) any Softaculous URL in the page ----
		if (preg_match('~https?://[^\s"\'<>\\\\]*softaculous[^\s"\'<>\\\\]*~i', $body, $match)) {
			return $this->makeAbsoluteUrl($match[0]);
		}

		return null;
	}

	/**
	 * DEBUG helper: returns exactly what the installer link sends back
	 * (headers + body). Use it if FetchSoftaculousLink() returns the wrong link:
	 *   $vp->login($user, $pass);
	 *   file_put_contents('softaculous.txt', $vp->GetSoftaculousResponse());
	 */
	public function GetSoftaculousResponse() {
		$this->IsUserLogin();
		return $this->panelRequest(
				   $this->cpanelUrl . "/panel/indexpl.php?option=installer&ttt=" . $this->getToken()
			   );
	}

	/**
	 * UPDATED: opens the panel's "Softaculous Apps Installer" link and returns
	 * the link it redirects to.
	 *
	 * The panel link (/panel/indexpl.php?option=installer&ttt=...) is requested,
	 * its redirect is read, and if that leads to another panel page the next
	 * redirect is read as well (up to 6 steps). The first address outside the
	 * panel is returned, since that is the Softaculous link.
	 *
	 * If the panel does not redirect at all, the installer link itself is
	 * returned, so a link is always given back.
	 */
	public function FetchSoftaculousLink() {
		$this->IsUserLogin();

		$startUrl = $this->cpanelUrl . "/panel/indexpl.php?option=installer&ttt=" . $this->getToken();
		$panelHost = parse_url($this->cpanelUrl, PHP_URL_HOST);

		$url = $startUrl;

		for ($hop = 0; $hop < 6; $hop++) {

			// Left the panel: this is the link the installer sends us to
			if (parse_url($url, PHP_URL_HOST) !== $panelHost) {
				return $url;
			}

			$next = $this->extractRedirectTarget($this->panelRequest($url));

			// No redirect, or a redirect to the same page: stop following
			if ($next === null || $next === $url) {
				break;
			}

			$url = $next;
		}

		// A panel page that never redirected: give back the installer link itself
		return ($url === $startUrl) ? $startUrl : $url;
	}

	public function showErrorPage($domainname = "", $option = "400") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));
		$xpath = '//input[@name="' . $option . '"]';
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=errorpages_configure",
					true,
					["domain_name" => $domainname],
					false,
					[$this->cookie]
				);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);

		$domxpath = new DOMXPath($dom);

		$values = $domxpath->query($xpath);
		return $values->item(0)->getAttribute("value");
	}

	public function UpdateErrorPages($domainname = "", $v400 = "", $v401 = "", $v403 = "", $v404 = "", $v503 = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));

		$url = $this->cpanelUrl . "/panel/indexpl.php?option=errorpages_change";

		$postData = [
						"domain_name" => $domainname,
						"400" => $v400,
						"401" => $v401,
						"403" => $v403,
						"404" => $v404,
						"503" => $v503
					];

		return $this->simpleCurl(
				   $url,
				   true,
				   $postData,
				   false,
				   [$this->cookie],
				   true
			   );
	}

	public function ShowPHPConfig($domainname = "", $option = "display_errors") {
		/* Returns the URL that has been set for an error page.
		 * Available options: "display_errors", "mbstring_http_input", "date_timezone".
		 * Returns displayerror if no option is given.
		 *
		 * Returning Values:
		 * display_errors: true - Enabled / false - Disabled (Boolean)
		 * mbstring_http_input: Value (String)
		 * date_timezone: Timezone (String)
		 */
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));
		if ($option !== "date_timezone") {
			$xpath = '//input[@name="' . $option . '"]';
		} else {
			$xpath = "//select[@name='date_timezone']/option[@selected]";
		}
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=phpchangeconfig_configure",
					true,
					["domain_name" => $domainname],
					false,
					[$this->cookie]
				);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);
		$domxpath = new DOMXPath($dom);
		$values = $domxpath->query($xpath);

		switch ($option) {
		case "mbstring_http_input":
			return $values->item(0)->getAttribute("value");
		case "date_timezone":
			return $values->item(0)->nodeValue;
		default:
			$checked = $domxpath->query("//input[@name='display_errors' and @checked]");
			if ($checked->length > 0) {
				return $checked->item(0)->getAttribute("value");
			}
			return null;
		}
	}

	public function SetPHPConfig($domainname = "", $displayerrors = "", $mbstringinput = "", $timezone = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));

		$displayerrors = strtolower((string)$displayerrors);

		if ($displayerrors === "1" || $displayerrors === "on") {
			$displayerrors = "On";
		} else {
			$displayerrors = "Off";
		}

		$response = $this->simpleCurl(
						$this->cpanelUrl . "/panel/indexpl.php?option=phpchangeconfig_change",
						true,
						[
							"domain_name" => $domainname,
							"display_errors" => $displayerrors,
							"mbstring_http_input" => $mbstringinput,
							"date_timezone" => $timezone,
							"B1" => "Alter PHP directives",
						],
						false,
						[$this->cookie]
					);

		return $response;
	}

	/* =====================================================================
	 * PHP VERSION (new in version 4)
	 * Page: /panel/indexpl.php?option=setphpversion
	 * ===================================================================== */

	/**
	 * Reads the PHP Version page once and returns what the other PHP version
	 * methods need:
	 *   [
	 *     "versions" => ["7.4", "8.1", ...],   // value of every <option>
	 *     "selected" => "8.4",                 // option marked as selected (or null)
	 *     "csrf"     => "...",                 // _rp_csrf value required to change the version
	 *   ]
	 */
	private function fetchPhpVersionData() {
		$this->IsUserLogin();

		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=setphpversion&ttt=" . $this->getToken(),
					false,
					[],
					false,
					[$this->cookie],
					true
				);

		if (empty($html)) {
			throw new Exception("Unable to retrieve the PHP version page.");
		}

		libxml_use_internal_errors(true);

		$dom = new DOMDocument();

		if (!@$dom->loadHTML($html)) {
			libxml_clear_errors();
			throw new Exception("Unable to parse the PHP version page.");
		}

		libxml_clear_errors();

		$xpath = new DOMXPath($dom);

		// <select name="php_version"> holds the available versions
		$select = $xpath->query('//select[@name="php_version"]');

		if ($select->length === 0) {
			throw new Exception(
				"php_version selector was not found on the VistaPanel PHP version page."
			);
		}

		$versions = [];
		$selected = null;

		foreach ($select->item(0)->getElementsByTagName("option") as $option) {
			$value = trim($option->getAttribute("value"));

			if ($value === "") {
				continue;
			}

			$versions[] = $value;

			// The current version carries the "selected" attribute
			if ($option->hasAttribute("selected")) {
				$selected = $value;
			}
		}

		if (empty($versions)) {
			throw new Exception("No PHP versions were found on the VistaPanel PHP version page.");
		}

		// CSRF token of the change form (falls back to any _rp_csrf input)
		$csrf = "";
		$csrfNode = $xpath->query('//form[contains(@action,"setphpversion")]//input[@name="_rp_csrf"]');

		if ($csrfNode->length === 0) {
			$csrfNode = $xpath->query('//input[@name="_rp_csrf"]');
		}

		if ($csrfNode->length > 0) {
			$csrf = $csrfNode->item(0)->getAttribute("value");
		}

		return [
				   "versions" => $versions,
				   "selected" => $selected,
				   "csrf" => $csrf,
			   ];
	}

	/**
	 * NEW: returns the PHP versions that can be selected.
	 * Example: ["7.4", "8.1", "8.2", "8.3", "8.4", "8.5"]
	 */
	public function ListPHPVersion() {
		$data = $this->fetchPhpVersionData();

		return $data["versions"];
	}

	/**
	 * NEW: returns the PHP version currently in use, e.g. "8.4".
	 * Throws an Exception if the panel does not mark a version as selected.
	 */
	public function FetchPHPVersion() {
		$data = $this->fetchPhpVersionData();

		if ($data["selected"] === null) {
			throw new Exception("The current PHP version was not found on the VistaPanel PHP version page.");
		}

		return $data["selected"];
	}

	/**
	 * NEW: changes the PHP version used by the account.
	 * The choice applies to all domains and subdomains, and the panel says a
	 * change takes about 30 seconds to take effect.
	 *
	 * @param string $version A version from ListPHPVersion(), e.g. "8.3"
	 *                        ("PHP 8.3" is accepted as well).
	 * @return bool true after the change request was accepted by the panel
	 */
	public function SetPHPVersion($version = "") {
		$this->IsUserLogin();

		// Accept "8.3", 8.3 and "PHP 8.3"
		$version = trim(preg_replace('/^php\s*/i', '', trim((string) $version)));

		$this->checkForEmptyParams(compact("version"));

		$data = $this->fetchPhpVersionData();

		if (!in_array($version, $data["versions"], true)) {
			throw new Exception(
				"Invalid PHP version. Available versions: " . implode(", ", $data["versions"]) . "."
			);
		}

		if ($data["csrf"] === "") {
			throw new Exception("Security token (_rp_csrf) was not found on the PHP version page.");
		}

		$result = $this->simpleCurl(
					  $this->cpanelUrl . "/panel/indexpl.php?option=setphpversion",
					  true,
					  [
						  "_rp_csrf" => $data["csrf"],
						  "php_version" => $version,
					  ],
					  false,
					  [$this->cookie],
					  true
				  );

		// Report an error message shown by the panel, if there is one
		libxml_use_internal_errors(true);

		$dom = new DOMDocument();

		if (!empty($result) && @$dom->loadHTML($result)) {
			$xpath = new DOMXPath($dom);

			$errorNodes = $xpath->query(
							  '//*[contains(@class,"alert-danger") or contains(@class,"alert-error")]'
						  );

			if ($errorNodes->length > 0) {
				$message = trim(preg_replace('/\s+/', ' ', $errorNodes->item(0)->textContent));

				libxml_clear_errors();

				throw new Exception(
					$message !== "" ? $message : "The panel did not accept the PHP version change."
				);
			}
		}

		libxml_clear_errors();

		return true;
	}

	/**
	 * UPDATED: Statistics ONLY (no general information).
	 *
	 * GetAccountStatistics()                  -> all statistics
	 * GetAccountStatistics("Bandwidth used")  -> one value (colon is optional)
	 * Returns null if the requested statistic does not exist.
	 * Keys keep their trailing colon, exactly as before.
	 */
	public function GetAccountStatistics($option = "") {

		if (!empty($option) && !str_ends_with($option, ":")) {
			$option = $option . ":";
		}

		$stats = $this->parseStatistics($this->fetchDashboard());

		if (empty($option)) {
			return $stats;
		}

		return isset($stats[$option]) ? $stats[$option] : null;
	}

	public function FetchCNAMERecords() {
		$this->IsUserLogin();
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=cnamerecords&ttt=" . $this->getToken(),
					false,
					null,
					false,
					[$this->cookie]
				);

		$dom = new DOMDocument();
		$dom->loadHTML($html);

		$rows = $dom->getElementsByTagName('tr');

		$array = [];
		for ($i = 2; $i < $rows->length; $i++) {
			$row = $rows->item($i);
			$cols = $row->getElementsByTagName('td');

			$cname = $cols->item(0)->nodeValue;
			if (!isset($cname)) {
				continue;
			}
			$destination = $cols->item(1)->nodeValue;

			$array[] = [
						   'Record' => $cname,
						   'Destination' => $destination,
					   ];
		}

		return $array;
	}

	public function createCNAMErecord($source, $domain, $dest) {

		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("source", "domain", "dest"));
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/modules-new/cnamerecords/add.php",
			true,
			[
				"source" => $source,
				"d_name" => $domain,
				"destination" => $dest,
			],
			false,
			[$this->cookie],
			true
		);
		return true;

	}

	private function FetchCNAMEDeletionLink($source) {
		$this->IsUserLogin();
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=cnamerecords&ttt=" . $this->getToken(),
					false,
					[],
					false,
					[$this->cookie]
				);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);
		libxml_clear_errors();

		$dom = new DOMDocument();
		$dom->loadHTML($html);
		$anchorTags = $dom->getElementsByTagName('a');

		foreach ($anchorTags as $anchorTag) {
			if (str_contains($anchorTag->getAttribute('href'), '?site=' . $source)) {
				return $anchorTag->getAttribute('href');
			}
		}
	}

	public function deleteCNAMErecord($source) {
		/* $source: The record source */
		$this->IsUserLogin();
		$link = $this->FetchCNAMEDeletionLink($source);
		$this->simpleCurl(
			$this->cpanelUrl . '/panel/' . $link,
			false,
			[],
			false,
			[$this->cookie]
		);

		return true;
	}

	public function FetchMXRecords() {

		$this->IsUserLogin();
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=mxrecords&ttt=" . $this->getToken(),
					false,
					null,
					false,
					[$this->cookie]
				);

		$dom = new DOMDocument();
		$dom->loadHTML($html);

		$rows = $dom->getElementsByTagName('tr');

		$array = [];
		for ($i = 2; $i < $rows->length; $i++) {
			$row = $rows->item($i);
			$cols = $row->getElementsByTagName('td');

			$domain = $cols->item(0)->nodeValue;
			if (!isset($domain)) {
				continue;
			}
			$mx = $cols->item(1)->nodeValue;
			$priority = $cols->item(2)->nodeValue;
			$array[] = [
						   'Domain' => $domain,
						   'MX' => $mx,
						   'Priority' => $priority,
					   ];
		}

		return $array;
	}

	public function createMXrecord($domain, $server, $priority) {


		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domain", "server"));
		if (in_array(["Domain" => $domain, "MX" => $server . ".", "Priority" => $priority], $this->FetchMXRecords())) {
			throw new Exception("Duplicate MX Record detected, please delete the old one first.");
		}
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/modules-new/mxrecords/add.php",
			true,
			[
				"d_name" => $domain,
				"Data" => $server,
				"Preference" => $priority,
			],
			false,
			[$this->cookie],
			true
		);
		return true;

	}

	private function FetchMXDeletionLink($domain, $srv, $priority) {
		$this->IsUserLogin();
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=mxrecords&ttt=" . $this->getToken(),
					false,
					[],
					false,
					[$this->cookie]
				);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);
		libxml_clear_errors();

		$dom = new DOMDocument();
		$dom->loadHTML($html);
		$anchorTags = $dom->getElementsByTagName('a');

		foreach ($anchorTags as $anchorTag) {
			if (
				str_contains($anchorTag->getAttribute('href'), '?site=' . $domain)
				&&
				str_contains($anchorTag->getAttribute('href'), '&data=' . $srv)
				&&
				str_contains($anchorTag->getAttribute('href'), '&aux=' . $priority)
			) {
				return $anchorTag->getAttribute('href');
			}

		}
	}

	public function DeleteMXRecord($domain, $srv, $priority) {

		$this->IsUserLogin();
		$link = $this->FetchMXDeletionLink($domain, $srv, $priority);
		$this->simpleCurl($this->cpanelUrl . '/panel/' . $link, false, [], false, [$this->cookie]);
		return true;
	}

	public function FetchSPFRecords() {
		$this->IsUserLogin();
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=spfrecords&ttt=" . $this->getToken(),
					false,
					null,
					false,
					[$this->cookie]
				);

		$dom = new DOMDocument();
		$dom->loadHTML($html);

		$rows = $dom->getElementsByTagName('tr');

		$array = [];
		for ($i = 2; $i < $rows->length; $i++) {
			$row = $rows->item($i);
			$cols = $row->getElementsByTagName('td');

			$domain = $cols->item(0)->nodeValue;
			if (!isset($domain)) {
				continue;
			}
			$data = $cols->item(1)->nodeValue;
			$array[] = [
						   'Domain' => $domain,
						   'Data' => $data,
					   ];
		}

		return $array;
	}

	public function CreateSPFRecord($domain, $data) {

		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domain", "data"));
		if (in_array(["Domain" => $domain, "Data" => $data], $this->FetchSPFRecords(), true)) {
			throw new Exception("Duplicate SPF Record detected, please delete the old one first.");
		}
		$this->simpleCurl(
			$this->cpanelUrl . "/panel/modules-new/spfrecords/add.php",
			true,
			[
				"d_name" => $domain,
				"Data" => $data,
			],
			false,
			[$this->cookie],
			true
		);
		return true;
	}

	private function FetchSPFDeletionLink($domain, $data) {
		$this->IsUserLogin();
		$html = $this->simpleCurl(
					$this->cpanelUrl . "/panel/indexpl.php?option=spfrecords&ttt=" . $this->getToken(),
					false,
					[],
					false,
					[$this->cookie]
				);
		$dom = new DOMDocument();
		libxml_use_internal_errors(true);
		$dom->loadHTML($html);
		libxml_clear_errors();

		$dom = new DOMDocument();
		$dom->loadHTML($html);
		$anchorTags = $dom->getElementsByTagName('a');

		foreach ($anchorTags as $anchorTag) {
			if (
				str_contains($anchorTag->getAttribute('href'), '?site=' . $domain)
				&&
				str_contains($anchorTag->getAttribute('href'), '&data=' . $data)
			) {
				return $anchorTag->getAttribute('href');
			}
		}
	}

	public function DeleteSPFRecord($domain, $data) {
		$this->IsUserLogin();
		$link = $this->FetchSPFDeletionLink($domain, $data);
		$this->simpleCurl($this->cpanelUrl . '/panel/' . $link, false, [], false, [$this->cookie]);
		return true;
	}

	public function ChangeEmail($newEmail, $confirmEmail) {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("newEmail", "confirmEmail"));

		if ($newEmail !== $confirmEmail) {
			throw new Exception("New email and confirmation email do not match.");
		}

		$token = $this->getToken();

		$url = $this->cpanelUrl . "/panel/indexpl.php?option=changeemail&ttt=" . urlencode($token);

		$postData = http_build_query([
										 "ttt" => $token,
										 "newemail" => $newEmail,
										 "confemail" => $confirmEmail,
										 "B1" => " Change   "
									 ]);

		$response = $this->simpleCurl(
						$url,
						true,
						$postData,
						false,
						[
							$this->cookie,
							"Content-Type: application/x-www-form-urlencoded"
						],
						true
					);

		return $response;
	}

	public function AddPasswordProtectionToFolder($domainName, $folderName, $username, $password) {
		$this->IsUserLogin();

		$postData = [
						"htaccess_username" => $username,
						"htaccess_password" => $password,
						"install_path" => $folderName,
						"domain_name" => $domainName,
						"Submit" => "Protect it!",
					];

		$response = $this->simpleCurl(
						$this->cpanelUrl . "/panel/indexpl.php?option=protectedfolders_add_user",
						true,
						$postData,
						false,
						[$this->cookie],
						true
					);

		if ($response === false || $response === null || $response === "") {
			return [
					   "success" => false,
					   "error" => "No response was received from VistaPanel."
				   ];
		}

		if (stripos($response, "error") !== false ||
											 stripos($response, "failed") !== false ||
													 stripos($response, "invalid") !== false) {
			return [
					   "success" => false,
					   "error" => $response
				   ];
		}

		return [
				   "success" => true,
				   "response" => $response
			   ];
	}

	public function createDNSRecord($recordType, $domain, $data = "", $destination = "", $priority = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("recordType", "domain"));

		switch (strtoupper($recordType)) {

		case "MX":
			$this->checkForEmptyParams(compact("data", "priority"));

			$endpoint = $this->cpanelUrl . "/panel/modules-new/mxrecords/add.php";

			$postData = http_build_query([
											 "d_name" => $domain,
											 "Data" => $data,
											 "Preference" => $priority
										 ]);
			break;

		case "SPF":
			$this->checkForEmptyParams(compact("data"));

			$endpoint = $this->cpanelUrl . "/panel/modules-new/spfrecords/add.php";

			$postData = http_build_query([
											 "d_name" => $domain,
											 "Data" => $data
										 ]);
			break;

		case "CNAME":
			$this->checkForEmptyParams(compact("data", "destination"));

			$endpoint = $this->cpanelUrl . "/panel/modules-new/cnamerecords/add.php";

			$postData = http_build_query([
											 "source" => $data,
											 "d_name" => $domain,
											 "destination" => $destination
										 ]);
			break;

		default:
			throw new Exception(
				"Unsupported record type. Use MX, SPF or CNAME."
			);
		}

		return $this->simpleCurl(
				   $endpoint,
				   true,
				   $postData,
				   false,
				   [
					   $this->cookie,
					   "Content-Type: application/x-www-form-urlencoded"
				   ],
				   true
			   );
	}

	public function AddDomain($domainname = "", $option = "", $domain_selected = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domainname"));

		$token = $this->getToken();

		switch ($option) {
		case "parked":
			$this->checkForEmptyParams(compact("domain_selected"));

			$endpoint = $this->cpanelUrl . "/panel/indexpl.php?option=parked_add";

			$postData = [
							"DomainName" => $domainname,
							"domain_selector" => $domain_selected,
							"B1" => "Add Parked Domain"
						];
			break;

		case "subdomain":
			$endpoint = $this->cpanelUrl . "/panel/indexpl.php?option=subdomains_add";

			$postData = [
							"DomainName" => trim($domainname),
							"domain_selector" => trim($domain_selected),
							"B1" => "Create"
						];
			break;
		case "addon":
			$endpoint = $this->cpanelUrl . "/panel/indexpl.php?option=domains_add";

			$postData = [
							"DomainName" => $domainname,
							"B1" => "Add Domain"
						];
			break;

		default:
			throw new Exception(
				"Invalid domain option. Use parked, subdomains or domains."
			);
		}

		$result = $this->simpleCurl(
					  $endpoint,
					  true,
					  $postData,
					  true,
					  [$this->cookie],
					  true
				  );

		$dom = new DOMDocument();
		libxml_use_internal_errors(true);

		if (@$dom->loadHTML($result)) {
			$xpath = new DOMXPath($dom);

			$errorNodes = $xpath->query(
							  '//*[contains(@class,"alert") or contains(@class,"error") or contains(@class,"alert-message")]'
						  );

			if ($errorNodes->length > 0) {
				$errors = [];

				foreach ($errorNodes as $node) {
					$text = trim(preg_replace('/\s+/', ' ', $node->textContent));

					if ($text !== "" && !in_array($text, $errors, true)) {
						$errors[] = $text;
					}
				}

				if (!empty($errors)) {
					throw new Exception(implode("\n", $errors));
				}
			}
		}

		return [
				   "success" => true,
				   "option" => $option,
				   "domain" => $domainname,
				   "domain_selected" => $domain_selected,
				   "response" => $result
			   ];
	}

	public function DeleteDomain($domain = "", $type = "") {
		$this->IsUserLogin();
		$this->checkForEmptyParams(compact("domain", "type"));

		switch ($type) {
		case "subdomain":
			$option = "subdomains_rem";
			break;

		case "parked":
			$option = "parked_rem";
			break;

		case "addon":
			$option = "domains_rem";
			break;

		default:
			throw new Exception(
				"Invalid domain type. Use subdomains, parked or domains."
			);
		}

		$url = $this->cpanelUrl .
			   "/panel/indexpl.php?option=" .
			   $option .
			   "&site=" .
			   urlencode($domain);

		$result = $this->simpleCurl(
					  $url,
					  false,
					  [],
					  true,
					  [$this->cookie],
					  true
				  );

		return true;
	}

	public function FileManager(): string
	{
		try {
			$this->IsUserLogin();

			$html = $this->simpleCurl(
				$this->cpanelUrl . "/panel/indexpl.php",
				false,
				[],
				false,
				[$this->cookie],
				true
			);

			if (empty($html)) {
				throw new Exception(
					"Unable to retrieve the cPanel dashboard."
				);
			}

			if (!preg_match(
				'~"url"\s*:\s*"(https?://filemanager\.ai/new3/index\.php\?[^"]+)"~i',
				$html,
				$matches
			)) {
				throw new Exception(
					"File Manager URL was not found."
				);
			}

			$url = str_replace('\\/', '/', $matches[1]);

			$url = html_entity_decode(
				$url,
				ENT_QUOTES | ENT_HTML5,
				"UTF-8"
			);

			if (!filter_var($url, FILTER_VALIDATE_URL)) {
				throw new Exception(
					"The File Manager URL is invalid."
				);
			}

			return $url;

		} catch (Throwable $e) {
			throw new Exception($e->getMessage(), 0, $e);
		}
	}

	public function Logout() {
		$this->IsUserLogin();
		$this->simpleCurl($this->cpanelUrl . "/panel/indexpl.php?option=signout", false, [], false, [$this->cookie]);
		$this->loggedIn = false;
		$this->vistapanelSession = "";
		$this->accountUsername = "";
		$this->cookie = "";
		return true;
	}
}
