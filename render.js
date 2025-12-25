// render.js
const puppeteer = require('puppeteer');
const fs = require('fs');

(async () => {
    const filePath = process.argv[2]; // PHP থেকে ফাইল পাথ আসবে

    if (!filePath) {
        console.error("No file path provided");
        process.exit(1);
    }

    try {
        const browser = await puppeteer.launch({
            headless: "new",
            args: ['--no-sandbox', '--disable-setuid-sandbox'] // সার্ভারের জন্য জরুরি
        });
        
        const page = await browser.newPage();
        
        // লোকাল ফাইল লোড করা
        const absPath = `file://${filePath}`;
        await page.goto(absPath, { waitUntil: 'networkidle0', timeout: 30000 });

        // JS লোড হওয়ার জন্য ৩ সেকেন্ড অপেক্ষা
        await new Promise(r => setTimeout(r, 3000));

        // কন্টেন্ট নেওয়া
        const content = await page.content();
        
        await browser.close();

        // আউটপুট প্রিন্ট করা (PHP এটি রিসিভ করবে)
        console.log(content);
        
    } catch (error) {
        console.error("Error:", error);
        process.exit(1);
    }
})();