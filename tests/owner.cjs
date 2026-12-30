if(process.env.MEEHA_DEMO!=='disposable')throw Error('Run only on disposable test databases')
const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict')
const host='http://127.0.0.1:'+(process.env.MEEHA_PORT||8765)+'/'
const password=process.env.MEEHA_TEST_PASSWORD,teamPass=require('crypto').randomBytes(16).toString('hex'),phrase=require('crypto').randomBytes(22).toString('hex')
;(async()=>{
const browser=await chromium.launch({channel:'chrome'})
const page=async()=>{let p=await browser.newPage({viewport:{width:1280,height:900}});p.on('dialog',d=>d.accept());p.setDefaultTimeout(7000);return p}
const owner=await page(),staff=await page()
async function go(p,q){let r=await p.goto(host+'?p='+q);assert.equal(r.status(),200,q);await p.locator('main').waitFor()}
async function post(p,action,fields,ok=true){
const f=p.locator('form').filter({has:p.locator('input[name=action][value="'+action+'"]')})
for(let [key,val] of Object.entries(fields)){
const input=f.locator('[name="'+key+'"]')
if(key==='archive')await input.setInputFiles(val)
else if(key==='roles[]'){for(const el of await input.all())await el.setChecked(val.includes(await el.getAttribute('value')))}
else if(await input.evaluate(e=>e.tagName)==='SELECT')await input.selectOption(val)
else await input.fill(val)}
await f.locator('button.primary').click()
await p.waitForLoadState('domcontentloaded')
if(ok)assert.equal(await p.locator('[role=alert]').count(),0,await p.locator('[role=alert]').first().textContent({timeout:200}).catch(()=>''));else await p.locator('[role=alert]').waitFor()}
async function login(p,email,pass){await go(p,'Dashboard');await post(p,'Login',{email,password:pass});await p.locator('aside').waitFor({state:'attached'})}
async function shot(p,name){await p.screenshot({path:'docs/screens/'+name+'.png',fullPage:true})}
await login(owner,'owner@example.invalid',password)
await go(owner,'Users&edit=1')
await post(owner,'User',{name:'Example cook',email:'cook@example.invalid',password:teamPass,'roles[]':['Production','Inventory'],current:password})
await shot(owner,'team')
await login(staff,'cook@example.invalid',teamPass)
assert.equal(await staff.locator('h1').textContent(),'Production')
for(let target of ['Users','Settings','Recovery','Reports&export=csv','Expenses','Payments','Activity','Orders'])assert.equal((await staff.request.get(host+'?p='+target)).status(),403)
const token=await staff.locator('aside form').evaluate(f=>Object.fromEntries(new FormData(f)))
for(const action of ['Backup','Restore','Settings','User','Expense','Payment','Order'])assert.equal((await staff.request.post(host+'?p=Production',{form:{...token,action}})).status(),403)
await owner.getByText('Edit access').first().click()
await post(owner,'User',{enabled:'0',current:password})
assert.match(await (await staff.request.get(host+'?p=Production')).text(),/Sign in/)
console.log('Multi-role account, access checks and invalidation passed')
await go(owner,'Recovery');await shot(owner,'recovery')
const backup=owner.waitForEvent('download')
await post(owner,'Backup',{current:password,passphrase:phrase,repeat:phrase})
const file=await backup;await file.saveAs('private/sample.enc')
await go(owner,'Sales')
const link=await owner.locator('a[href*="doc="]').first().getAttribute('href')
await owner.goto(host+link)
assert.equal(await owner.locator('.seal').textContent(),'PART PAID')
const id=new URL(owner.url()).searchParams.get('doc')
await go(owner,'Payments&new=Payment&id='+id)
await post(owner,'Payment',{amount:'3000'})
for(let width of [58,80]){
await owner.goto(host+link+'&width='+width)
assert.equal(await owner.locator('.seal').textContent(),'PAID')
await owner.setViewportSize({width:390,height:844})
assert.equal(await owner.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
await owner.locator('.ticket').screenshot({path:'docs/screens/invoice'+width+'.png'})
const r=await owner.request.get(owner.url()+'&export=pdf'),pdf=await r.body()
assert.equal(pdf.subarray(0,4).toString(),'%PDF')
fs.writeFileSync('private/ticket'+width+'.pdf',pdf)
const size=pdf.toString('latin1').match(/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)\s+([\d.]+)/)
assert(size&&Math.abs(Number(size[1])-width*72/25.4)<1&&Number(size[2])<2000,JSON.stringify(size?.slice(1)))
}
console.log('Payment stamps and thermal sizes passed')
await go(owner,'Recovery')
const restore={archive:'private/sample.enc',current:password,passphrase:phrase,confirm:'RESTORE'}
await post(owner,'Restore',{...restore,passphrase:phrase+'x'},false)
await post(owner,'Restore',restore)
await login(owner,'owner@example.invalid',password)
await owner.goto(host+link)
assert.equal(await owner.locator('.seal').textContent(),'PART PAID')
await go(owner,'Recovery')
assert.equal(await owner.locator('[name=safety] option').count(),2)
await go(owner,'Users')
assert.match(await owner.locator('main').innerText(),/Disabled/)
console.log('Backup, wrong password, restore, safety copy and team preservation passed')
await browser.close()
})().catch(e=>{console.error(e);process.exit(1)})
