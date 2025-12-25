<?php
// index.php

// কনফিগারেশন
define('BOT_TOKEN', '7957964528:AAHRK-jcaRbwGcrVIuULX6hn9-SREPQMvtM');
define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');

// ইনকামিং আপডেট রিসিভ করা
$content = file_get_contents("php://input");
$update = json_decode($content, true);

if (!$update) {
    echo "Bot is running...";
    exit;
}

// লগিং (অপশনাল - ডিবাগিং এর জন্য)
file_put_contents('log.txt', print_r($update, true), FILE_APPEND);

// মেসেজ প্রসেসিং
if (isset($update['message']['document'])) {
    $chat_id = $update['message']['chat']['id'];
    $doc = $update['message']['document'];
    $file_name = $doc['file_name'] ?? 'unknown.html';
    $file_id = $doc['file_id'];

    // শুধুমাত্র HTML ফাইল চেক করা
    $ext = pathinfo($file_name, PATHINFO_EXTENSION);
    if (!in_array(strtolower($ext), ['html', 'htm'])) {
        sendMessage($chat_id, "❌ দয়া করে একটি HTML ফাইল পাঠান (.html বা .htm এক্সটেনশন)");
        exit;
    }

    sendMessage($chat_id, "🔍 ফাইলটি এনালাইজ করা হচ্ছে...");

    // ১. ফাইল ডাউনলোড করা
    $file_path = getTelegramFile($file_id);
    if (!$file_path) {
        sendMessage($chat_id, "❌ ফাইল ডাউনলোড করতে ব্যর্থ।");
        exit;
    }

    $local_file = __DIR__ . "/temp_" . time() . "_" . $file_name;
    file_put_contents($local_file, file_get_contents($file_path));

    sendMessage($chat_id, "🔓 ডিক্রিপ্ট করা হচ্ছে (Virtual Browser-এ রান হচ্ছে)...");

    // ২. Node.js স্ক্রিপ্ট কল করে ডিক্রিপ্ট করা
    // এখানে render.js ফাইলটি থাকতে হবে
    $node_command = "node render.js " . escapeshellarg($local_file);
    $decrypted_content = shell_exec($node_command);

    if (empty($decrypted_content)) {
        sendMessage($chat_id, "❌ ডিক্রিপ্ট করতে ব্যর্থ বা ফাইলটি এম্পটি।");
        @unlink($local_file);
        exit;
    }

    // ৩. কোড ক্লিন করা (BeautifulSoup এর PHP ভার্সন logic)
    sendMessage($chat_id, "✨ কোড বিউটিফাই করা হচ্ছে...");
    $clean_html = cleanAndFormatHtml($decrypted_content);

    // ৪. ফাইল সেভ করা এবং পাঠানো
    $output_filename = "decrypted_" . $file_name;
    $output_path = __DIR__ . "/" . $output_filename;
    file_put_contents($output_path, $clean_html);

    sendDocument($chat_id, $output_path, "✅ সফলভাবে ডিক্রিপ্ট করা হয়েছে!\n\nবটটি PHP এবং Puppeteer ব্যবহার করেছে।");

    // টেম্পোরারি ফাইল ডিলিট
    @unlink($local_file);
    @unlink($output_path);

} else {
    // ওয়েলকাম মেসেজ বা অন্য টেক্সট হ্যান্ডলিং
    if (isset($update['message']['text'])) {
        sendMessage($update['message']['chat']['id'], "হ্যালো! আমাকে একটি .html ফাইল পাঠান ডিক্রিপ্ট করার জন্য।");
    }
}

// --- হেল্পার ফাংশন ---

function cleanAndFormatHtml($html) {
    // এরর সাপ্রেস করা (HTML5 ট্যাগ এর জন্য)
    libxml_use_internal_errors(true);
    
    $dom = new DOMDocument();
    // UTF-8 ফিক্স
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    
    $scripts = $dom->getElementsByTagName('script');
    
    // স্ক্রিপ্ট রিমুভ লজিক (লুপ উল্টো দিক থেকে চালাতে হয় যাতে ইনডেক্স ঠিক থাকে)
    for ($i = $scripts->length - 1; $i >= 0; $i--) {
        $script = $scripts->item($i);
        // যদি স্ক্রিপ্ট বড় হয় (এনক্রিপশন কোড), রিমুভ করো
        if (strlen($script->textContent) > 500) {
            $script->parentNode->removeChild($script);
        }
    }
    
    $dom->formatOutput = true;
    return $dom->saveHTML();
}

function sendMessage($chat_id, $text) {
    $data = ['chat_id' => $chat_id, 'text' => $text];
    file_get_contents(API_URL . "sendMessage?" . http_build_query($data));
}

function getTelegramFile($file_id) {
    $url = API_URL . "getFile?file_id=" . $file_id;
    $response = json_decode(file_get_contents($url), true);
    
    if ($response['ok']) {
        $file_path = $response['result']['file_path'];
        return "https://api.telegram.org/file/bot" . BOT_TOKEN . "/" . $file_path;
    }
    return null;
}

function sendDocument($chat_id, $file_path, $caption) {
    $url = API_URL . "sendDocument";
    
    $curl = curl_init();
    $cfile = new CURLFile($file_path);
    
    $data = [
        'chat_id' => $chat_id,
        'document' => $cfile,
        'caption' => $caption
    ];
    
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_POST, true);
    curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    
    $result = curl_exec($curl);
    curl_close($curl);
    
    return $result;
}
?>