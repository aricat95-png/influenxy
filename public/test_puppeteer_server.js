const puppeteer = require('puppeteer');

(async () => {
    console.log('Testing Puppeteer installation...');
    
    try {
        const browser = await puppeteer.launch({
            headless: true,
            args: [
                '--no-sandbox',
                '--disable-setuid-sandbox',
                '--disable-dev-shm-usage',
                '--disable-accelerated-2d-canvas',
                '--disable-gpu',
                '--disable-web-security',
                '--disable-features=VizDisplayCompositor'
            ]
        });
        
        const page = await browser.newPage();
        await page.goto('https://example.com');
        
        const title = await page.title();
        console.log('✅ Puppeteer works! Page title:', title);
        
        await browser.close();
        
        console.log('✅ Installation successful!');
        
    } catch (error) {
        console.log('❌ Error:', error.message);
        console.log('Try running with additional flags or check server requirements');
    }
})();
