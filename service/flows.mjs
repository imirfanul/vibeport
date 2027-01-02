// All checks run in a fresh, opted-in loopback fixture. Only fixed sample values are submitted.
export const definitions={
  blocks:['product','cart','checkout','javascript'],
  variable:['variation','product','cart','checkout','javascript'],
  wpforms:['required','accepted','javascript'],
  navigation:['links','search','javascript']
};
async function store(page,steps,variable){
  const form=page.locator('form.cart');
  const title=(await page.locator('h1.product_title').first().innerText()).trim();
  if(!title)throw Error('Missing product title.');
  let variationId;
  if(variable){
    const options=form.locator('.variations select');
    await options.first().waitFor();
    for(const select of await options.all()){
      const choice=await select.locator('option:not([disabled]):not([value=""])').first().getAttribute('value');
      if(!choice)throw Error('Missing variation option.');
      await select.selectOption(choice);
    }
    await page.waitForFunction(()=>Number(document.querySelector('form.cart input.variation_id')?.value)>0);
    variationId=Number(await form.locator('input.variation_id').inputValue());
    steps.variation=true;
  }
  const add=form.locator(variable?'.woocommerce-variation-add-to-cart-enabled button.single_add_to_cart_button:not(.disabled)':'button.single_add_to_cart_button');
  await add.waitFor();
  await Promise.all([page.waitForResponse(r=>r.request().isNavigationRequest()&&r.request().method()==='POST'),add.click()]);
  await page.waitForLoadState('domcontentloaded');
  const cartUrl=await page.evaluate(()=>window.wc_add_to_cart_params?.cart_url);
  if(cartUrl){
    const target=new URL(cartUrl,page.url());
    if(target.origin!==new URL(page.url()).origin)throw Error('Unexpected cart URL.');
    const link=page.locator('main a:visible');
    const index=await link.evaluateAll((anchors,href)=>anchors.findIndex(a=>a.href===href),target.href);
    if(index>=0)await link.nth(index).click();
    else await page.goto(target.href,{waitUntil:'domcontentloaded'});
  }else await page.locator('a.wc-forward:not(.checkout-button)').first().click();
  steps.product=true;
  const row=page.locator('.wc-block-cart-items__row .wc-block-components-product-name').filter({hasText:title});
  await row.first().waitFor();
  if(variable){
    const reply=await page.request.get(new URL('/wp-json/wc/store/v1/cart',page.url()).href,{maxRedirects:0});
    if(!reply.ok()||!(await reply.json()).items.some(item=>item.id===variationId&&item.quantity===1))
      throw Error('The selected variation did not reach the cart.');
    await reply.dispose();
  }
  steps.cart=true;
  await page.locator('.wc-block-cart__submit-button').first().click();
  const checkout=page.locator('.wp-block-woocommerce-checkout');
  await checkout.locator('input[type=email]').first().waitFor();
  await checkout.locator('.wc-block-components-product-name').filter({hasText:title}).first().waitFor({state:'attached'});
  await checkout.locator('.wc-block-components-checkout-place-order-button').waitFor();
  steps.checkout=true;
}

async function wpforms(page,steps){
  const form=page.locator('form.wpforms-form');
  await form.first().waitFor();
  if(await form.count()!==1)throw Error('Use one WPForms form.');
  const id=await form.locator('[name="wpforms[id]"]').inputValue();
  if(!/^\d+$/.test(id))throw Error('Missing WPForms ID.');
  const inputs=form.locator('.wpforms-field input:visible,.wpforms-field textarea:visible,.wpforms-field select:visible');
  const fields=[];
  for(const input of await inputs.all()){
    const type=await input.evaluate(el=>el.type);
    if(!['email','text','textarea'].includes(type)||await input.inputValue()!=='')throw Error('Expected empty text and email fields.');
    fields.push([input,type==='email'?'visitor@example.com':'Disposable form test']);
  }
  if(!fields.length||!await form.locator('[required]:visible').count())throw Error('No required field.');
  const submit=form.locator('button.wpforms-submit');
  await submit.click();
  await form.locator('.wpforms-error:visible,[aria-invalid=true]:visible,:invalid:visible').first().waitFor();
  steps.required=true;
  for(const [field,value] of fields){await field.fill(value);await field.blur();}
  await submit.click();
  await page.locator('#wpforms-confirmation-'+id+',#wpforms-confirmation-full-'+id).first().waitFor();
  steps.accepted=true;
}

async function navigation(page,url,steps){
  const menu=await page.locator('main nav a[href]').count()?'main nav a[href]':'nav a[href]';
  const links=await page.locator(menu).evaluateAll(list=>list.map(a=>a.href));
  const paths=[...new Set(links.map(link=>new URL(link)).filter(u=>u.origin===url.origin&&!u.username&&!u.password&&!u.search&&
    /^\/(?:[A-Za-z0-9_-]+\/)*[A-Za-z0-9_-]*$/.test(u.pathname)&&!/^\/wp-(admin|json|content|includes)\b/.test(u.pathname)).map(u=>u.pathname))];
  if(!paths.length||paths.length>30)throw Error('Expected 1–30 local navigation links.');
  for(const path of paths){
    const r=await page.request.get(url.origin+path,{maxRedirects:0,timeout:15000});
    const ok=r.ok()&&r.headers()['x-vibeport-fixture']==='journeys-v1';
    await r.dispose();
    if(!ok)throw Error('A local navigation destination failed or redirected.');
  }
  steps.links=true;
  const term=(await page.locator('main h1').first().innerText()).trim();
  if(!term||term.length>120)throw Error('Expected a short, searchable page heading.');
  const r=await page.goto(url.origin+'/?s='+encodeURIComponent(term),{waitUntil:'domcontentloaded'});
  if(!r?.ok()||r.headers()['x-vibeport-fixture']!=='journeys-v1')throw Error('Search failed.');
  await page.waitForFunction(href=>Array.from(document.querySelectorAll('main a[href]')).some(a=>a.href===href),url.href);
  steps.search=true;
}
export async function runFlow(mode,page,url,steps){
  if(mode==='blocks'||mode==='variable')return store(page,steps,mode==='variable');
  if(mode==='wpforms')return wpforms(page,steps);
  if(mode==='navigation')return navigation(page,url,steps);
  throw Error('Unknown browser test.');
}
