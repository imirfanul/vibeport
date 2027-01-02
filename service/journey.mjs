#!/usr/bin/env node
import {definitions,runFlow} from './flows.mjs';
import {chromium} from 'playwright';
import {open,readFile,stat} from 'node:fs/promises';
const [mode,pageUrl,output,mapping,...extra]=process.argv.slice(2);
const url=new URL(pageUrl);
if(!['cart','form',...Object.keys(definitions)].includes(mode)||!output?.endsWith('.json')||url.hostname!=='127.0.0.1'||
   !['http:','https:'].includes(url.protocol)||url.username||url.password||url.search||url.hash)
  throw Error('Use a supported test, a disposable loopback URL without credentials and a JSON output path.');
if(extra.length||mapping!==undefined&&mode!=='form')throw Error('Only form accepts one optional mapping file.');
const samples={name:'Test Visitor',email:'visitor@example.com',subject:'Fixture',message:'Disposable form test'};
let fields={'your-name':'name','your-email':'email','your-subject':'subject','your-message':'message'};
if(mapping!==undefined){
  const file=await stat(mapping);
  if(!file.isFile()||file.size>4096)throw Error('Choose a local field map up to 4 KiB.');
  fields=JSON.parse(await readFile(mapping,'utf8'));
  if(!fields||typeof fields!=='object'||Array.isArray(fields)||!Object.keys(fields).length||Object.keys(fields).length>20||
     Object.entries(fields).some(([key,value])=>!/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/.test(key)||
        typeof value!=='string'||!Object.hasOwn(samples,value)))
    throw Error('Map 1–20 form field names to name, email, subject or message.');
}
// Reserve a fresh result before any browser actions. Never overwrite a map or an older result.
const destination=await open(output,'wx',0o600);
let browser;
const steps=Object.hasOwn(definitions,mode)?Object.fromEntries(definitions[mode].map(k=>[k,false])):mode==='cart'?{product:false,cart:false,checkout:false}:{required:false,accepted:false};
const result={schema:'vibeport-journey-1',type:'journey_'+mode,page:url.href,steps};
try{
  browser=await chromium.launch({executablePath:process.env.VP_CHROMIUM||undefined});
  const page=await browser.newPage({serviceWorkers:'block'});
  page.setDefaultTimeout(60000);
  let errors=0;
  page.on('pageerror',()=>errors++);
  await page.route('**/*',route=>{
    const dest=new URL(route.request().url());
    if(dest.origin!==url.origin||dest.searchParams.get('wc-ajax')==='checkout'||
      (route.request().method()==='POST'&&/\/wc\/store\/(?:v[0-9]+\/)?checkout(?:\/|$)/.test(dest.pathname)))return route.abort();
    return route.continue();
  });
  const response=await page.goto(url.href,{waitUntil:'domcontentloaded'});
  if(!response?.ok()||page.url()!==url.href||response.headers()['x-vibeport-fixture']!=='journeys-v1')
    throw Error('Use a dedicated VibePort loopback fixture with mail suppression enabled.');
  if(Object.hasOwn(definitions,mode)){
    await runFlow(mode,page,url,steps);
    await page.waitForLoadState('load');
    if(errors)throw Error('Uncaught JavaScript errors during the journey.');
    steps.javascript=true;
  }else if(mode==='cart'){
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
    await page.waitForFunction(()=>typeof window.wpcf7?.submit==='function');
    if(await form.count()!==1)throw Error('Provide one Contact Form 7 form.');
    const id=await form.locator('input[name="_wpcf7"]').inputValue();
    if(!/^[0-9]+$/.test(id))throw Error('Missing form ID.');
    const inputs=[];
    for(const [name,kind] of Object.entries(fields)){
      const selector=kind==='email'?'input[type=email]':':is(input[type=text],textarea)';
      const input=form.locator(selector+'[name="'+name+'"]');
      if(await input.count()!==1||!await input.isVisible()||!await input.isEditable()||await input.inputValue()!=='')
        throw Error('Each mapping must match one empty, visible and editable field of the expected type.');
      inputs.push([input,samples[kind]]);
    }
    const submit=async()=>{
      const [feedback]=await Promise.all([
        page.waitForResponse(r=>r.request().method()==='POST'&&
          new URL(r.url()).pathname.endsWith('/contact-form-7/v1/contact-forms/'+id+'/feedback')),
        form.locator('[type=submit]').click()
      ]);
      if(!feedback.ok())throw Error('Form feedback request failed.');
      return (await feedback.json()).status;
    };
    if(await submit()!=='validation_failed')throw Error('Empty form did not return validation errors.');
    steps.required=true;
    // Validation can remove inline errors on blur and move the submit control.
    // Finish editing before Playwright locates the button for the second click.
    for(const [input,value] of inputs){
      await input.fill(value);
      await input.blur();
    }
    if(await submit()!=='mail_sent')throw Error('Form did not acknowledge the test submission.');
    steps.accepted=true;
  }
}finally{
  try{
    await browser?.close();
    result.captured=Math.floor(Date.now()/1000);
    await destination.writeFile(JSON.stringify(result));
  }finally{await destination.close();}
  console.log(mode,steps);
}
