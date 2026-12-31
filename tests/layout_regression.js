// Run only against the isolated update package prepared by checks.yml.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {chromium} = require('playwright-core');
const root = path.join(process.env.RUNNER_TEMP, 'site/txt');
const baseURL = 'http://127.0.0.1:8765';
const brand = '云笺 & 手记';
const seed = (file, value) => fs.writeFileSync(path.join(root, file), value, {flag:'wx'});
const configText = fs.readFileSync('config.example.php','utf8').replace("'TxtHarbor'", "'云笺 &amp; 手记'");
seed('config.php', configText.replace("0 => '留言',", "0 => '留言', 1 => '工作',"));
// Keep the one-category composer fixture independent of PHP's opcode cache.
fs.mkdirSync(path.join(root,'single'));
for (const file of ['write.php','inc','VERSION']) {
  fs.cpSync(path.join(root,file),path.join(root,'single',file),{recursive:true});
}
seed('single/config.php',configText);
let body = '<?php die(); ?>', index = '';
for (const [subject,content] of [
  ['十二月的阅读清单','《小王子》、海边的卡夫卡，还有一本关于航海的书。'],
  ['周末出行备忘','周六上午九点在码头碰面，记得带上相机和水。'],
  ['海边散步','今天沿着海岸走了很远，看见一艘白色帆船慢慢驶出港口。']
]) {
  const post = (1766200000 + index.length * 360) + '|0|V2JSON:' + Buffer.from(JSON.stringify({subject,content})).toString('base64') + '| ';
  index += (body.length + '|' + post.length).padEnd(15);
  body += post;
}
seed('data/file.php',body);
seed('data/index.txt',index);
seed('data/space.txt','');
const token = crypto.randomBytes(32).toString('hex');
const digest = s => crypto.createHash('sha256').update(s).digest('hex');
const record = {pw:digest('REPLACE_WITH_YOUR_NEW_PASSWORD_HASH'), exp:Math.floor(Date.now()/1000)+600};
seed('data/admin_sessions.php','<?php exit; ?>\n'+JSON.stringify({[digest(token)]:record}));


// Use a fresh copy of the fixture after the read-only layout checks.
async function checkManagement(browser, errors) {
  const page = await browser.newPage({baseURL,viewport:{width:390,height:820}});
  page.setDefaultTimeout(5000);
  page.on('pageerror',e=>errors.push(e.message));
  await page.context().addCookies([{url:baseURL,name:'th_admin_auth',value:token}]);
  const cards = page.locator('.message-card');
  const form = page.locator('#mainform');
  const total = page.locator('.archive-total');
  const batch = name => page.locator('#manage').getByText(name,{exact:true});
  const single = () => cards.first().locator('.delete-entry-btn');
  const submit = async (button,status=200) => {
    const [response] = await Promise.all([
      page.waitForResponse(r => r.url().endsWith('/run.php') && r.request().method()==='POST'),
      button.click()
    ]);
    assert.equal(response.status(),status);
    const result = await response.json();
    assert.equal(result.ok,status===200);
    await page.waitForFunction(()=>!document.querySelector('#mainform[aria-busy=true]'));
    return result;
  };
  const manageURL = '/index.php?admin_run=1&order=1';
  let posts = 0, accept = false, navigations = 0, loseResponse = false;
  page.on('dialog',dialog=>accept ? dialog.accept() : dialog.dismiss());
  page.on('framenavigated',frame=>{if(frame===page.mainFrame()) navigations++;});
  await page.route('**/run.php', async route=>{
    const request = route.request();
    if (request.resourceType()!=='fetch') return route.abort();
    posts++;
    if (loseResponse) {
      loseResponse = false;
      const committed = await route.fetch();
      assert.equal(committed.status(),200);
      return route.abort('failed');
    }
    return route.continue();
  });
  await page.goto('/');
  await single().click();
  assert.equal(posts,0);
  assert.equal(await cards.count(),3);
  accept = true;
  const denied = await form.locator('[name=delete_token]').inputValue();
  await form.locator('[name=delete_token]').evaluate(el=>el.value='invalid');
  await submit(single(),403);
  assert.equal(await cards.count(),3);
  assert.ok(await single().isEnabled());
  await form.locator('[name=delete_token]').evaluate((el,value)=>el.value=value,denied);
  const before = posts;
  await single().evaluate(el=>{el.click();el.click();});
  await page.waitForFunction(()=>document.querySelector('.archive-total').textContent==='2');
  assert.equal(posts,before+1);
  assert.equal(await cards.count(),2);
  assert.equal(navigations,1);
  assert.equal(fs.statSync(path.join(root,'data/index.txt')).size,30);
  console.log('PASS: cancel, expired request, double click and immediate deletion without iframe or reload');

  await page.goto(manageURL);
  const checkbox = () => cards.last().locator('.message-meta input');
  const replyButton = page.locator('#replydiv button');
  const draft = page.locator('#replydiv textarea');
  await form.locator('[name=delete_token]').evaluate(el=>el.value='invalid');
  await submit(single(),403);
  await form.locator('[name=delete_token]').evaluate((el,value)=>el.value=value,denied);
  await cards.first().getByText('回复',{exact:true}).click();
  assert.ok(await replyButton.isEnabled());
  assert.ok(await draft.isEditable());
  console.log('PASS: failed delete does not disable subsequent replies');
  await checkbox().check();
  await draft.fill('测试回复 <b>原文</b>');
  await batch('更改分类').click();
  assert.deepEqual(await page.locator('#manage_area label span').allTextContents(),['留言','工作']);
  await page.locator('#manage_area').getByText('工作',{exact:true}).click();
  await submit(page.locator('#manage_area button'));
  assert.equal(await cards.last().locator('.area').innerText(),'工作');
  assert.equal(await page.locator('#replydiv textarea').inputValue(),'测试回复 <b>原文</b>');
  await submit(page.locator('#replydiv button'));
  assert.equal(await cards.first().locator('.ad_reply .entry-raw').textContent(),'测试回复 <b>原文</b>');
  await checkbox().check();
  await submit(single());
  assert.ok(await checkbox().isChecked());
  await submit(batch('删除'));
  assert.equal(await total.innerText(),'0');
  assert.equal(await page.locator('.archive-empty').count(),1);
  assert.equal(await cards.count(),0);
  assert.equal(fs.readFileSync(path.join(root,'data/file.php'),'utf8'),'<?php die(); ?>');
  console.log('PASS: category change, draft, reply, independent selection and empty list');

  let rows = '', records = '<?php die(); ?>';
  for (let i=0;i<11;i++) {
    const post = (1766200000+i)+'|0|entry '+i+(i===0?'||':'| ');
    rows += (records.length+'|'+post.length).padEnd(15);
    records += post;
  }
  fs.writeFileSync(path.join(root,'data/file.php'),records);
  fs.writeFileSync(path.join(root,'data/index.txt'),rows);
  await page.goto(manageURL+'&pn=10&p=2');
  assert.equal(await cards.count(),1);
  await submit(cards.locator('.approved button'));
  assert.equal(await page.locator('.approved').count(),0);
  assert.equal(await cards.getByText('回复',{exact:true}).count(),1);
  await submit(single());
  assert.equal(await cards.count(),10);
  assert.equal(await total.innerText(),'10');
  assert.equal(await form.getAttribute('data-page'),'1');
  assert.equal(await page.locator('.archive-pager').count(),0);
  assert.equal(new URL(page.url()).searchParams.get('pn'),'10');
  assert.equal(new URL(page.url()).searchParams.get('admin_run'),'1');
  await batch('全选').click();
  fs.writeFileSync(path.join(root,'data/index.txt'),rows.slice(15,-15));
  await submit(batch('删除'),409);
  assert.equal(await cards.count(),9);
  assert.equal(fs.statSync(path.join(root,'data/index.txt')).size,135);
  await cards.first().getByText('回复',{exact:true}).click();
  await draft.fill('未发出的草稿');
  const originalPosts = posts;
  loseResponse = true;
  await single().click();
  await page.waitForFunction(()=>document.querySelector('.archive-total').textContent==='8');
  assert.equal(await cards.count(),8);
  assert.equal(posts,originalPosts+1);
  assert.match(await page.locator('#text-toast').innerText(),/重新读取列表/);
  assert.equal(await draft.inputValue(),'未发出的草稿');
  assert.ok(await draft.isVisible());
  assert.ok(!await draft.isEditable());
  assert.ok(await replyButton.isHidden());
  assert.equal(await cards.locator('#replydiv').count(),0);
  accept = false;
  await cards.first().getByText('回复',{exact:true}).click();
  assert.equal(await draft.inputValue(),'未发出的草稿');
  accept = true;
  await cards.first().getByText('回复',{exact:true}).click();
  assert.equal(await draft.inputValue(),'');
  assert.ok(await draft.isEditable());
  assert.ok(await replyButton.isVisible());
  assert.equal(posts,originalPosts+1);
  console.log('PASS: missing target preserves draft without keeping a stale card or changing its recipient');
  const request = await page.request.post('/run.php',{form:{
    act:'del',ajax:'1',selection_count:'2','id[]':await checkbox().inputValue(),
    delete_token:await form.locator('[name=delete_token]').inputValue()
  }});
  assert.equal(request.status(),422);
  assert.equal(fs.statSync(path.join(root,'data/index.txt')).size,120);
  console.log('PASS: recover missing acknowledgement by reading once, reject truncated batch');
  await draft.fill('准备删除这条留言');
  await submit(single());
  assert.ok(await draft.isDisabled());
  assert.equal(await cards.count(),7);
  await cards.first().getByText('回复',{exact:true}).click();
  assert.ok(await replyButton.isEnabled());
  await draft.fill('删除后可以继续回复');
  await submit(replyButton);
  assert.equal(await cards.first().locator('.ad_reply .entry-raw').textContent(),'删除后可以继续回复');
  console.log('PASS: successful deletion closes the old editor and leaves the next reply usable');
  await batch('全选').click();
  const deleted = await submit(batch('删除'));
  assert.equal(deleted.ids.length,7);
  assert.equal(await total.innerText(),'0');
  assert.equal(await page.locator('.archive-empty').count(),1);
  console.log('PASS: approval, last-page fallback, stale selection conflict and multi-delete');
  await page.context().close();
}

async function run() {
  // Replace only the HTTP boundary in the disposable, already unpacked package.
  const bundled=path.join(root,'inc/entries.php');
  const src=fs.readFileSync(bundled,'utf8');
  const mock=fs.readFileSync('tests/photo_fixture.php','utf8').slice(5);
  const a=src.indexOf('function th_cloud_http('), b=src.indexOf('function th_cloud_request(');
  assert.ok(a>0 && b>a);
  fs.writeFileSync(bundled,src.slice(0,a)+mock+src.slice(b));

  const browser = await chromium.launch({channel:'chrome'});
  const errors = [];
  try {
    for (const width of [1200,390,320]) {
      const page = await browser.newPage({baseURL,viewport:{width,height:850}});
      page.setDefaultTimeout(3500);
      page.on('pageerror',e => errors.push(e.message));
      const visit = async (url, title, status=200) => {
        const response = await page.goto(url);
        assert.equal(response.status(),status,url);
        assert.equal(await page.title(),brand+' · '+title,url);
        assert.equal(await page.locator('#top .brand-name').innerText(),brand);
        assert.equal(await page.locator('main .intro h1').count(),1);
        assert.equal(await page.locator('main .intro h1').evaluate(h=>h.firstChild.textContent.trim()),title);
        const result = await page.evaluate(() => {
          const rect = q => document.querySelector(q).getBoundingClientRect();
          const overflow = [...document.querySelectorAll('body *')].filter(el=>el.getBoundingClientRect().right>innerWidth+1);
          return [Math.round(rect('#logo').left-rect('.intro').left),document.documentElement.scrollWidth-innerWidth,
            overflow.slice(0,3).map(x=>x.tagName+'#'+x.id+'.'+x.className)];
        });
        if (result[0] || result[1]>0) errors.push([width,title,...result]);
        console.log(width, title, result);
      };
      await visit('/','留言列表');
      assert.equal(await page.locator('.open-entry').count(),3);
      const link = await page.locator('.open-entry').first().getAttribute('href');
      await page.click('#theme-toggle');
      await visit(link,'留言详情');
      assert.equal(await page.locator('html').getAttribute('data-theme'),'dark');
      assert.equal(await page.locator('.open-entry').count(),0);
      await visit('/write.php','新建留言');
      assert.equal(await page.locator('[name="posttype"]:checked').inputValue(), '0');
      await visit('/single/write.php','新建留言');
      assert.equal(await page.locator('[name="posttype"]').inputValue(), '0');
      await visit('/admin.php','管理员登录');
      assert.equal(await page.locator('[name="login_from"]').inputValue(),'admin');
      await visit('/index.php?admin_run=1','管理员登录');
      assert.equal(await page.locator('[name="login_from"]').inputValue(),'index');
      await visit('/update.php','请先登录',403);
      await visit('/0.php','站点维护');
      await page.context().addCookies([{url:baseURL,name:'th_admin_auth',value:token}]);
      await visit('/index.php?admin_run=1','留言管理');
      await page.getByText('全选',{exact:true}).click();
      assert.equal(await page.locator('.message-meta input:checked').count(),3);
      await page.getByText('不选',{exact:true}).click();
      assert.equal(await page.locator('.message-meta input:checked').count(),0);
      if (width <= 450) {
        const rows = await page.locator('.entry-buttons').first().evaluate(el => {
          const rects = [...el.children].map(a=>a.getBoundingClientRect());
          return rects.map(r=>rects.filter(o=>o.top===r.top).length);
        });
        assert.deepEqual(rows,[3,3,3,3,3,3]);
      }
      await page.click('.admin-nav summary');
      await page.click('#theme-menu-toggle');
      assert.equal(await page.locator('.admin-links').isVisible(),false);
      await page.click('.admin-nav summary');
      assert.equal(await page.locator('#theme-menu').isVisible(),false);
      await page.keyboard.press('Escape');
      assert.equal(await page.locator('.admin-links').isVisible(),false);
      await visit('/admin.php','站点设置');
      await visit('/update.php','版本更新');
      await visit(link+'&edit=1','编辑留言');
      await page.locator('.brand-name').evaluate(el => {el.textContent = '很长的自定义站点名称'.repeat(5)});
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
      await page.context().close();
    }
    await checkManagement(browser,errors);
    await checkPhotos(browser,errors);
    assert.deepEqual(errors,[]);
  } finally { await browser.close(); }
}
run().catch(err=>{ console.error(err); process.exitCode=1; });


async function checkPhotos(browser,errors) {
  const context=await browser.newContext({baseURL,viewport:{width:390,height:850}});
  const page=await context.newPage();
  const guest=await browser.newPage({baseURL});
  page.setDefaultTimeout(6500);guest.setDefaultTimeout(5000);
  page.on('pageerror',e=>errors.push(e.message));
  await page.context().addCookies([{url:baseURL,name:'th_admin_auth',value:token}]);
  await page.goto('/admin.php');
  await page.getByRole('button',{name:'图片存储',exact:true}).click();
  const form=page.locator('#photo-settings');
  for (const w of [1200,390,320]) {
    await page.setViewportSize({width:w,height:850});
    for (const p of ['imagekit','qiniu','r2']) {
      await form.locator('[name=provider]').selectOption(p);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),p+' '+w);
    }
  }
  await form.locator('[name=mode]').selectOption('admin');
  assert.equal(await form.locator('[name=r2_bucket]').inputValue(),'txtharbor');
  await form.locator('[data-r2-paste]').evaluate(el=>{
    const dt=new DataTransfer();
    dt.setData('text/plain','Token value\nignored-value\nAccess Key ID\ndummy-user\nSecret Access Key\ndummy-password\nhttps://'+'a'.repeat(32)+'.r2.cloudflarestorage.com');
    el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:dt,bubbles:true,cancelable:true}));
  });
  assert.equal(await form.locator('[name=r2_account]').inputValue(),'a'.repeat(32));
  assert.equal(await form.locator('[name=r2_secret]').inputValue(),'dummy-password');
  const test=form.locator('[data-op=test]');
  await page.context().clearCookies();
  const [expiredSession]=await Promise.all([page.waitForResponse(r=>r.url().endsWith('media=session')),test.click()]);
  assert.equal(expiredSession.status(),401);
  await form.locator('[data-login]').waitFor({state:'visible'});
  assert.equal(await form.locator('[name=r2_secret]').inputValue(),'dummy-password');
  await page.context().addCookies([{url:baseURL,name:'th_admin_auth',value:token}]);
  await form.locator('[name=csrf]').evaluate(el=>el.value='outdated');
  const [probe]=await Promise.all([page.waitForResponse(r=>r.url().endsWith('media=test')),test.click()]);
  assert.equal(probe.status(),200,await probe.text());
  assert.ok(!probe.request().postData().includes('ignored-value'));
  assert.match(probe.request().headers()['content-type'],/^application\/json/);
  const packet=probe.request().postDataJSON();
  assert.ok(!Object.hasOwn(packet.fields,'csrf') && packet.fields.mode==='admin' && packet.fields.r2_secret==='dummy-password');
  assert.ok(/^[a-f0-9]{64}$/.test(packet.proof));
  await page.waitForFunction(()=>document.querySelector('#photo-settings output').textContent.includes('均成功'));
  // Rejected requests must never save fields, even if the browser has a valid admin session.
  const headers={'X-TxtHarbor':'settings','Content-Type':'application/json'};
  const post=async (body,extra={})=>page.request.post('/admin.php?media=save',{headers:{...headers,...extra},data:body});
  const save={...packet,action:'save'};
  assert.equal((await post({...save,proof:'invalid'})).status(),403);
  assert.equal((await post({...save,proof:undefined})).status(),403);
  assert.equal((await post(save,{'Sec-Fetch-Site':'cross-site'})).status(),403);
  assert.equal((await post(save,{'X-TxtHarbor':'invalid'})).status(),403);
  assert.equal((await post(packet)).status(),400);
  assert.equal((await post('{')).status(),400);
  assert.equal((await post('x'.repeat(16385))).status(),413);
  assert.equal((await guest.request.post('/admin.php?media=save',{headers,data:save})).status(),401);
  assert.ok(!fs.readFileSync(path.join(root,'data/cloud_photos.php'),'utf8').includes('dummy-password'));
  console.log('PASS: JSON settings keep session checks and reject missing proof, invalid source, damaged and oversized bodies before saving');
  const submit=form.locator('button[type=submit]');
  const fail=path.join(root,'fake-bucket/fail-GET');
  fs.writeFileSync(fail,'');
  const [err]=await Promise.all([page.waitForResponse(r=>r.url().endsWith('media=verify')),submit.click()]);
  assert.equal(err.status(),422);
  assert.ok(!fs.readFileSync(path.join(root,'data/cloud_photos.php'),'utf8').includes('dummy-password'));
  fs.unlinkSync(fail);
  await Promise.all([page.waitForNavigation(),submit.click()]);
  console.log('PASS: R2 paste, expired session recovery, refreshed CSRF and failed verification rollback');
  assert.ok(!(await page.content()).includes('dummy-password'));
  await guest.goto('/write.php');
  assert.equal(await guest.locator('.photo-picker').count(),0);
  assert.equal((await guest.request.post('/run.php?media=upload',{form:{csrf:'bad'}})).status(),403);
  await page.goto('/write.php');
  const input=page.locator('.photo-picker input');
  const png=await page.locator('h1').screenshot();
  const file={name:'截图.png',mimeType:'image/png',buffer:png};
  const publish=page.locator('button[type=submit]');
  const content=page.locator('#content');
  let uploads=0;
  page.on('request',r=>{if(r.url().endsWith('media=upload'))uploads++;});
  await input.setInputFiles([file,file]);
  await page.waitForFunction(()=>document.querySelectorAll('.photo-row').length===2);
  const refs=async()=>[...(await content.inputValue()).matchAll(/th-local:([a-f0-9]+)/g)].map(m=>m[1]);
  const order=await refs();
  await page.locator('.photo-earlier').last().click();
  assert.deepEqual(await refs(),order.reverse());
  await page.locator('.photo-remove').last().click();
  assert.equal((await refs()).length,1);
  await page.locator('#subject').fill('本地测试');
  await page.locator('#publish-access-password').fill('never-save');
  await page.waitForFunction(()=>document.querySelector('.draft-bar small')?.textContent.includes('已存本机'));
  await page.reload();
  await page.locator('.draft-bar').getByText('恢复',{exact:true}).click();
  assert.equal(await page.locator('#subject').inputValue(),'本地测试');
  assert.equal(await page.locator('#publish-access-password').inputValue(),'');
  assert.ok(await page.locator('.photo-row img').evaluate(img=>img.src.startsWith('blob:')));
  assert.equal(uploads,0);
  assert.equal(fs.readdirSync(path.join(root,'fake-bucket')).length,0);
  await page.locator('#subject').fill('');
  await page.locator('#publish-access-password').fill('z9y7');
  console.log('PASS: local-only IndexedDB draft, image order, password omission and manual restore');
  await page.locator('.photo-remove').click();
  await input.setInputFiles({...file,buffer:Buffer.from('invalid file')});
  await publish.click();
  await page.waitForSelector('.photo-retry:visible');
  await page.locator('.photo-remove').click();
  let failNext=true, cancelNext=true;
  await page.route('**/run.php?media=upload',async route=>{
    if(cancelNext) {cancelNext=false;await new Promise(r=>setTimeout(r,800));return route.abort().catch(()=>{});}
    if (failNext) {failNext=false;return route.abort('failed');}
    return route.continue();
  });
  await input.setInputFiles(file);
  for (const event of ['paste','drop']) {
    await content.evaluate((el,[event,data])=>{
      const dt=new DataTransfer();
      dt.items.add(new File([Uint8Array.from(atob(data),c=>c.charCodeAt(0))],'paste.png',{type:'image/png'}));
      el.dispatchEvent(event==='paste'?new ClipboardEvent(event,{bubbles:true,clipboardData:dt}):new DragEvent(event,{bubbles:true,dataTransfer:dt}));
    },[event,png.toString('base64')]);
  }
  await page.waitForFunction(()=>document.querySelectorAll('.photo-row .photo-remove:enabled').length===3);
  await publish.click();await page.locator('.photo-cancel:visible').click();
  await page.waitForFunction(()=>document.querySelector('.photo-row.failed span')?.textContent.includes('取消'));
  await page.locator('.photo-retry:visible').click();
  await page.waitForFunction(()=>document.querySelector('.photo-row.failed span')?.textContent.includes('连接中断'));
  const [published]=await Promise.all([page.waitForResponse(r=>r.url().endsWith('/run.php') && r.request().method()==='POST'),page.locator('.photo-retry:visible').click()]);
  const reply=await published.json();
  assert.ok(reply.ok,reply.message);
  await page.waitForURL(/focus=/);
  assert.equal(fs.readdirSync(path.join(root,'fake-bucket')).length,9);
  const link=page.locator('.photo-open').first();
  const image=await link.getAttribute('href');
  const downloadPath='/'+image.replace('media=view','media=download');
  assert.equal((await guest.request.get(downloadPath)).status(),404);
  await link.click();
  await page.getByRole('link',{name:'下载原图'}).waitFor();
  await page.keyboard.press('Escape');
  assert.equal((await guest.request.get('/'+image)).status(),404);
  assert.equal((await guest.request.get('/'+image+'&small=1')).status(),404);
  await guest.goto('/'+reply.share_url);
  await guest.locator('#entry-unlock-password').fill('z9y7');
  await guest.locator('.entry-unlock-submit').click();
  await guest.waitForSelector('.photo-open');
  await guest.setViewportSize({width:320,height:650});
  await guest.locator('.photo-open').first().click();
  await guest.waitForFunction(()=>document.querySelector('dialog img')?.naturalWidth>0);
  const originalLink=guest.getByRole('link',{name:'下载原图'});
  await originalLink.waitFor();
  assert.ok(await guest.locator('dialog.photo-viewer').evaluate(d=>d.scrollWidth<=d.clientWidth && d.getBoundingClientRect().right<=innerWidth));
  const [actual]=await Promise.all([guest.waitForEvent('download'),originalLink.click()]);
  assert.match(actual.suggestedFilename(),/^TxtHarbor-[0-9a-f]{12}-original\.png$/);
  assert.ok(fs.readFileSync(await actual.path()).equals(png));
  assert.ok(await originalLink.isVisible());
  await guest.keyboard.press('ArrowRight');
  await guest.locator('.photo-nav').getByText('2 / 3').waitFor();
  await originalLink.waitFor();
  await guest.getByRole('button',{name:'放大',exact:true}).click();
  assert.ok(await guest.locator('.photo-stage.zoomed').isVisible());
  await guest.getByRole('button',{name:'还原缩放'}).click();
  const rect=await guest.locator('.photo-stage').boundingBox();
  await guest.mouse.move(rect.x+35,rect.y+40);
  await guest.mouse.down();
  await guest.mouse.move(rect.x+180,rect.y+40,{steps:4});
  await guest.mouse.up();
  await guest.locator('.photo-nav').getByText('1 / 3').waitFor();
  await originalLink.waitFor();
  const [archive]=await Promise.all([guest.waitForEvent('download'),guest.locator('.photo-all').click()]);
  assert.equal(archive.suggestedFilename(),'TxtHarbor-images.zip');
  const zipPath=await archive.path();
  const exec=require('node:child_process').execFileSync;
  exec('unzip',['-tq',zipPath]);
  assert.equal(exec('unzip',['-Z1',zipPath],{encoding:'utf8'}).trim().split('\n').length,3);
  assert.ok(exec('unzip',['-p',zipPath]).equals(Buffer.concat([png,png,png])));
  console.log('PASS: gallery navigation, zoom and ZIP of three byte-identical files');
  const download=await guest.request.get(downloadPath+'&small=1');
  assert.equal(download.headers()['content-type'],'image/png');
  assert.match(download.headers()['content-disposition'],/^attachment;/);
  assert.match(download.headers()['cache-control'],/no-store/);
  assert.ok((await download.body()).equals(png));
  await guest.keyboard.press('Escape');
  console.log('PASS: archive and 320px detail viewer, real original download matches upload byte for byte after unlock');
  // Emulate a pre-1.6.4 photo in the disposable index only.
  const idxPath=path.join(root,'data/cloud_photos.php');
  const prevIndex=fs.readFileSync(idxPath,'utf8');
  const legacy=JSON.parse(prevIndex.split('\n')[1]);
  const imageId=new URL(image,baseURL).searchParams.get('photo');
  delete legacy.files[imageId].objects.original;
  fs.writeFileSync(idxPath,'<?php exit; ?>\n'+JSON.stringify(legacy));
  await guest.locator('.photo-open').first().click();
  const oldLink=guest.getByRole('link',{name:'下载大图'});
  await oldLink.waitFor();
  const [oldDownload]=await Promise.all([guest.waitForEvent('download'),oldLink.click()]);
  assert.match(oldDownload.suggestedFilename(),/-preview\.webp$/);
  assert.ok(fs.readFileSync(await oldDownload.path()).equals(await (await guest.request.get('/'+image)).body()));
  await guest.keyboard.press('Escape');
  fs.writeFileSync(idxPath,prevIndex);
  console.log('PASS: legacy viewer offers WebP preview only');
  const metaPath=path.join(root,'data/entry_meta.php');
  const metaText=fs.readFileSync(metaPath,'utf8');
  const expired=JSON.parse(metaText.slice(metaText.indexOf('\n')+1));
  expired.entries[reply.share_url.split('=')[1]].expires_at=1;
  fs.writeFileSync(metaPath,'<?php exit; ?>\n'+JSON.stringify(expired));
  assert.equal((await guest.request.get('/'+image)).status(),404);
  assert.equal((await guest.request.get(downloadPath)).status(),404);
  assert.equal((await page.request.get(downloadPath)).status(),200);
  assert.equal((await page.request.get('/'+image)).status(),200);
  fs.writeFileSync(metaPath,metaText);
  console.log('PASS: upload retry and expiry revoke direct guest access but retain admin access');
  await page.goto('/write.php');
  await page.waitForTimeout(350);
  assert.equal(await page.locator('.draft-bar button').count(),0);
  await page.goto('/admin.php#library');
  await page.waitForSelector('[data-photos] article');
  assert.equal(await page.locator('[data-photos] article').count(),3);
  await page.locator('[data-audit]').click();
  await page.waitForFunction(()=>document.querySelector('.library>output').textContent.includes('残留 0 张'));
  await page.locator('[data-photos] article button').first().click();
  await page.waitForFunction(()=>document.querySelector('[data-photos] article output').textContent==='云端文件正常');
  await page.locator('[data-reindex]').click();
  await page.waitForFunction(()=>document.querySelector('.library>output').textContent.includes('已优化 1 条'));
  for (const width of [1200,390,320]) {
    await page.setViewportSize({width,height:740});
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  }
  await page.locator('[data-panel=site]').click();
  await page.locator('#runtime-check summary').click();
  await page.locator('[data-runtime]').click();
  await page.waitForFunction(()=>document.querySelector('[data-check-message]').textContent.includes('禁止缓存'));
  console.log('PASS: successful publish clears local draft, inventory, local audit, metered cloud check and runtime status');
  await page.goto('/'+reply.share_url+'&edit=1');
  const stale=await page.context().newPage();
  await stale.goto('/'+reply.share_url+'&edit=1');
  await stale.locator('[name=subject]').fill('旧标签标题');
  await page.locator('[name=subject]').fill('新版标题');
  await page.locator('button[type=submit]').click();
  await page.waitForURL(/saved=1/);
  const [conflict]=await Promise.all([stale.waitForResponse(r=>r.url().includes('entry.php') && r.request().method()==='POST'),stale.locator('button[type=submit]').click()]);
  assert.equal(conflict.status(),409);
  assert.equal(await stale.locator('[name=subject]').inputValue(),'旧标签标题');
  assert.equal((await guest.request.get(downloadPath)).status(),200);
  await stale.close();
  await page.goto('/'+reply.share_url+'&edit=1');
  assert.equal(await page.locator('[name=subject]').inputValue(),'新版标题');
  console.log('PASS: two tabs cannot silently overwrite an edit or delete its attachments');
  assert.equal(await page.locator('.photo-remove').count(),3);
  await page.locator('.photo-remove').first().click();
  await page.locator('button[type=submit]').click();
  await page.waitForURL(/saved=1/);
  assert.equal((await guest.request.get('/'+image)).status(),404);
  assert.equal((await guest.request.get(downloadPath)).status(),404);
  assert.equal(fs.readdirSync(path.join(root,'fake-bucket')).length,6);
  const next=await page.locator('.photo-open').first().getAttribute('href');
  assert.equal((await guest.request.get('/'+next)).status(),200);
  page.on('dialog',d=>d.accept());
  await page.goto('/index.php?admin_run=1');
  await page.locator('.delete-entry-btn').first().click();
  await page.waitForSelector('.archive-empty');
  assert.equal((await guest.request.get('/'+next)).status(),404);
  assert.equal((await guest.request.get('/'+next.replace('media=view','media=download'))).status(),404);
  const index=JSON.parse(fs.readFileSync(path.join(root,'data/cloud_photos.php'),'utf8').split('\n')[1]);
  assert.equal(Object.keys(index.trash).length,0);
  // Files removed during composition were never uploaded. The three published
  // images have now been removed by one edit and one message deletion.
  assert.equal(Object.keys(index.files).length,0);
  assert.equal(Object.keys(index.pending).length,0);
  assert.equal(Object.keys(index.detaching||{}).length,0);
  assert.equal(fs.readdirSync(path.join(root,'fake-bucket')).length,0);
  console.log('PASS: compact cloud settings, secret masking, private image-only publishing, clipboard, drop, removal, unlock and deletion');
  await guest.context().close();await page.context().close();
}
