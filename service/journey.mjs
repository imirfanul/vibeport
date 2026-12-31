#!/usr/bin/env node
import {chromium} from 'playwright';
import {writeFile} from 'node:fs/promises';
const [mode,pageUrl,output]=process.argv.slice(2);
const url=new URL(pageUrl);
if(!['cart','form'].includes(mode)||!output?.endsWith('.json')||url.hostname!=='127.0.0.1'||
   !['http:','https:'].includes(url.protocol)||url.username||url.password||url.search||url.hash)
  throw Error('Use cart or form, a disposable loopback URL without credentials and a JSON output path.');
const browser=await chromium.launch({executablePath:process.env.VP_CHROMIUM||undefined});
const steps=mode==='cart'?{product:false,cart:false,checkout:false}:{required:false,accepted:false};
const result={schema:'vibeport-journey-1',type:'journey_'+mode,page:url.href,steps};
try{
  const page=await browser.newPage({serviceWorkers:'block'});
  page.setDefaultTimeout(30000);
  await page.route('**/*',route=>{
    const dest=new URL(route.request().url());
    if(dest.origin!==url.origin||dest.searchParams.get('wc-ajax')==='checkout')return route.abort();
    return route.continue();
  });
  const response=await page.goto(url.href,{waitUntil:'domcontentloaded'});
  if(!response?.ok()||page.url()!==url.href||response.headers()['x-vibeport-fixture']!=='journeys-v1')
    throw Error('Use a dedicated VibePort loopback fixture with mail suppression enabled.');
  if(mode==='cart'){
    const add=page.locator('form.cart button.single_add_to_cart_button');
    await add.waitFor();
    steps.product=true;
    await add.click();
    await page.waitForLoadState('domcontentloaded');
    await page.locator('a.wc-forward:not(.checkout-button)').first().click();
    await page.locator('.woocommerce-cart-form .cart_item').first().waitFor();
    steps.cart=true;
    await page.locator('.wc-proceed-to-checkout a.checkout-button').first().click();
    await page.locator('form.checkout #billing_first_name').waitFor();
    await page.locator('form.checkout .cart_item').first().waitFor();
    await page.locator('form.checkout #place_order').waitFor();
    steps.checkout=true;
  }else{
    const form=page.locator('.wpcf7 form');
    const submit=async()=>{
      const pending=page.waitForResponse(r=>r.request().method()==='POST'&&r.url().includes('/feedback'));
      await form.locator('[type=submit]').click();
      return (await (await pending).json()).status;
    };
    await page.waitForFunction(()=>typeof window.wpcf7?.submit==='function');
    if(await submit()!=='validation_failed')throw Error('Empty form did not return validation errors.');
    steps.required=true;
    for(const [name,value] of Object.entries({'your-name':'Test Visitor','your-email':'visitor@example.com','your-subject':'Fixture','your-message':'Disposable form test'}))
      await form.locator('[name="'+name+'"]').fill(value);
    if(await submit()!=='mail_sent')throw Error('Form did not acknowledge the test submission.');
    steps.accepted=true;
  }
}finally{
  await browser.close();
  result.captured=Math.floor(Date.now()/1000);
  await writeFile(output,JSON.stringify(result),{mode:0o600});
  console.log(mode,steps);
}
