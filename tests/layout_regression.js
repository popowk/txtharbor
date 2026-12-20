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
seed('config.php', fs.readFileSync('config.example.php','utf8').replace("'TxtHarbor'", "'云笺 &amp; 手记'"));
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

async function run() {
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
    assert.deepEqual(errors,[]);
  } finally { await browser.close(); }
}
run().catch(err=>{ console.error(err); process.exitCode=1; });
