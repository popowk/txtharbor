/* TxtHarbor-build:1.6.5 */
/*
* 程序名称：162100留言本（吧）
* 程序编码：UTF-8
* 作者：162100.com
* 网址：http://bbs.162100.com
* 声明：仅供代码爱好者学习交流，禁用于商业目的，请保留此版权信息
*/

var main = null;
var htmlbody = parent != null && parent != self ? window.parent: window.self;
var listenTimeout = null;

main = {

	getCookie: function(name) {
		var arr = document.cookie.match(new RegExp("(^| )" + name + "=([^;]*)(;|$)"));
		if (arr != null && arr != false) {
			return decodeURIComponent(arr[2]);
		} else {
			//return undefined;
			return null;
		}
	},

	addSubmitSafe_: function(img, text, fun, T) {
		var s = htmlbody.document.getElementById('submit_safe_in22');
		if (s != null) {
	        // Legacy server messages can contain user-controlled text. Never parse it as HTML.
        s.textContent = '';
        var icon = htmlbody.document.createElement('img');
        icon.src = 'img/' + (img === 'ok' ? 'ok' : 'i') + '.gif';
        icon.alt = '';
        s.appendChild(icon);
        s.appendChild(htmlbody.document.createTextNode(' ' + String(text)));
		} else {
			htmlbody.main.addSubmitSafe();
			this.addSubmitSafe_(img, text);
		}
		if (!arguments[2] || arguments[2] == 'undefined') {
			fun = "main.delSubmitSafe()";
		}
		if (!arguments[3] || arguments[3] == 'undefined') {
			T = 3000;
		}
		if (listenTimeout != null) {
			clearTimeout(listenTimeout);
			listenTimeout = null;
		}
        var callback = typeof fun === 'function' ? fun : function() {
            // Preserve legacy known navigation/close actions, but never eval strings.
            if (fun === 'htmlbody.location.reload();' || fun === 'htmlbody.location.reload()') htmlbody.location.reload();
            else main.delSubmitSafe();
        };
        listenTimeout = setTimeout(callback, T);
	},

	addSubmitSafe: function() {
		var parShowH = htmlbody.document.documentElement.clientHeight || htmlbody.window.innerHeight;
		parShowH = !isNaN(parShowH) && parShowH > 0 ? parShowH + 'px' : '100%';
		var s = htmlbody.document.getElementById('submit_safe');
		if (s == null) {
			var s = document.createElement('DIV');
			s.id = 'submit_safe';
			s.style.height = parShowH;
			htmlbody.document.body.appendChild(s);
		} else {
			s.style.height = parShowH;
		}

		s.innerHTML = '<div id="submit_safe_in"></div><table width="100%" height="100%" cellpadding="0" cellspacing="0" id="submit_safe_in2"><tr><td><div id="submit_safe_in22">&#x8BF7;&#x7A0D;&#x5019; &#x2026;</div></td></tr></table>';

		htmlbody.document.getElementById('submit_safe_in2').onmousedown = function() {
			htmlbody.document.getElementById('submit_safe_in22').innerHTML = '&#x6B63;&#x5728;&#x5173;&#x95ED; &#x2026;';
			listenTimeout = setTimeout(main.delSubmitSafe, 1500);
		};
	},

	delSubmitSafe: function() {
		if (listenTimeout != null) {
			clearTimeout(listenTimeout);
			listenTimeout = null;
		}
		var o = document.getElementById('submit_safe_in2');
		if (o != null && o.onmousedown != null) {
			o.onmousedown = null;
		}
		o = null;
		while (htmlbody.document.getElementById('submit_safe') != null) {
			htmlbody.document.getElementById('submit_safe').style.display = 'none';
			htmlbody.document.body.removeChild(htmlbody.document.getElementById('submit_safe'));
		}
	},
	
	strlen: function (str) {
    	return Array.from ? Array.from(str).length : str.length
	},

	postChk: function() {
		var s = document.getElementById('subject');
		var min_word_count = this.minWordCount != 'undefined' && !isNaN(this.minWordCount) && this.minWordCount > 0 ? this.minWordCount : 7;
		if (s != null) {
			var str1 = s.value;
			if (str1 != '') {
				var len1 = this.strlen(str1);
				if (len1 < min_word_count) {
					this.addSubmitSafe_('i', '留言题目请' + min_word_count + '个字符起');

					s.style.backgroundColor = '#FFFD45';
					return false;
				}
				if (len1 > this.maxSubjectWordCount) {
					this.addSubmitSafe_('i', '请缩短你的留言题目至100字符以下。现在为' + len1 + '字符，大约得减' + (len1 - this.maxSubjectWordCount) + '字符');

					s.style.backgroundColor = '#FFFD45';
					return false;
				}
			}
		}
		var c = document.getElementById('content');
		if (c != null) {
			var str2 = c.value;
			var len2 = this.strlen(str2);
			if (str2.trim() === '' || len2 < min_word_count) {
				this.addSubmitSafe_('i', '留言内容请' + min_word_count + '个字符起');

				c.style.backgroundColor = '#FFFD45';
				return false;
			}

			if (len2 > this.maxContentWordCount) {
				this.addSubmitSafe_('i', '请缩短你的留言内容至' + this.maxContentWordCount + '字符以下。现在为' + len2 + '字符，大约得减' + (len2 - this.maxContentWordCount) + '字符');

				c.style.backgroundColor = '#FFFD45';
				return false;
			}
		}
		var i = document.getElementById('imcode');
		if (i != null) {
			var str3 = i.value.replace(/[\u200b-\u200f\uFEFF\u202a-\u202e]/ig, '').replace(/^\s+|\s+$/g, '');
			if (str3 == '' || (str3 != '' && str3 != this.getCookie('regimcode_162100bbs'))) {
				this.addSubmitSafe_('i', (str3 == '' ? '验证码不能空！' : '验证码不符！'));

				i.style.backgroundColor = '#FFFD45';
				return false;
			} else {
				i.value = str3;
			}
		}
		return true;
	},

    showSubmitFeedback: function(message, error) {
        var el = document.getElementById('submit-feedback');
        if (!el) { this.notify(message, error); return; }
        el.textContent = message;
        el.className = error ? 'submit-feedback submit-error' : 'submit-feedback submit-ok';
        el.hidden = false;
    },

    submitMessage: function(event, form) {
        if (this._writeBusy) { if (event) event.preventDefault(); return false; }
        if (!this.postChk()) { if (event) event.preventDefault(); return false; }
        // Keep the legacy hidden-iframe path as a fallback for old browsers.
        if (!window.fetch || !window.FormData || !window.Promise) {
            this.addSubmitSafe();
            return true;
        }
        if (event) event.preventDefault();
        var that = this;
        var submitButton = form.querySelector('button[type="submit"]');
        var oldLabel = submitButton ? submitButton.innerHTML : '';
        var feedback = document.getElementById('submit-feedback');
        if (feedback) feedback.hidden = true;
        this._writeBusy = true;
        if (submitButton) { submitButton.disabled = true; submitButton.textContent = '正在提交…'; }
        var data = new FormData(form);
        data.set('ajax', '1');
        Promise.resolve(form.thPrepare?form.thPrepare(data):data).then(function(){
          return fetch(form.action, {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
          });
        }).then(function(response) {
            return response.text().then(async function(body) {
                var result;
                try { result = JSON.parse(body); } catch (e) {
                    throw new Error('服务器未返回有效结果（HTTP ' + response.status + '），可能是 PHP 报错或文件权限问题，请检查服务器错误日志。提交状态无法确认，请先查看留言列表，避免重复发布。');
                }
                if (!response.ok || !result || result.ok !== true) {
                    throw new Error(result && result.message ? result.message : '发布失败（HTTP ' + response.status + '）');
                }
                if (!result.url || !/^\.\/\?focus=\d+-\d+$/.test(result.url)) {
                    throw new Error('服务端已确认保存，但未返回有效跳转位置。请到留言列表查看，避免重复发布。');
                }
                if (form.thDone) await form.thDone();
                that.showSubmitFeedback('发布成功，正在定位刚提交的留言…', false);
                var passwordField = form.querySelector('input[name="access_password"]');
                var password = passwordField ? passwordField.value : '';
                if (password && result.share_url && /^entry\.php\?id=[a-f0-9]{24}$/.test(result.share_url)) {
                    var link = new URL(result.share_url, window.location.href);
                    link.hash = 'key=' + encodeURIComponent(password);
                    // Copy the password-bearing link only after the server confirms the save.
                    return that.copyShareText(link.href).then(function() {
                        window.location.replace(result.url);
                    });
                }
                window.location.replace(result.url);
            });
        }).catch(function(err) {
            that.showSubmitFeedback(err && err.message ? err.message : '网络异常，无法确认是否已提交，请先查看留言列表，避免重复发布。', true);
            if (form.thRelease) form.thRelease();
            that._writeBusy = false;
            if (submitButton) { submitButton.disabled = false; submitButton.innerHTML = oldLabel; }
        });
        return false;
    },

    runGetWordCount: function(id, limit) {
        var c = document.getElementById(id);
        var counter = document.getElementById('max_words_' + id);
        if (!c || !counter) return;
        var len = this.strlen(c.value);
        counter.textContent = len + ' / ' + limit + ' 字符';
        counter.classList.toggle('over-limit', len > limit);
    },

    clearInput: function(id) {
        var c = document.getElementById(id || 'content');
        if (!c) return;
        c.value = '';
        c.dispatchEvent(new Event('input',{bubbles:true}));
        this.runGetWordCount(c.id, c.id === 'subject' ? this.maxSubjectWordCount : this.maxContentWordCount);
        c.focus();
    },

    pasteInput: async function(id) {
        var c = document.getElementById(id || 'content');
        if (!c) return;
        try {
            if (!navigator.clipboard || !navigator.clipboard.readText) throw new Error('unavailable');
            var text = await navigator.clipboard.readText();
            c.setRangeText(text, c.selectionStart, c.selectionEnd, 'end');
            c.dispatchEvent(new Event('input', {bubbles:true}));
            c.focus();
        } catch(e) {
            // Browser permissions require a secure context (HTTPS or localhost).
            c.focus();
            this.notify('无法自动读取剪贴板，请按 Ctrl+V / ⌘V 粘贴', true);
        }
    },

    copyShareText: function(value) {
        var that = this;
        var manual = function () {
            var t = document.createElement('textarea');
            t.value = value;
            t.setAttribute('readonly', 'readonly');
            t.style.cssText = 'position:fixed;left:-200vw;top:0;opacity:0';
            document.body.appendChild(t); t.select();
            var success = false;
            try { success = document.execCommand('copy'); } catch (_) { }
            t.remove();
            if (!success) window.prompt('请手动复制分享链接（含访问密码）', value);
            else that.notify('分享链接已复制');
            return success;
        };
        if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
            return navigator.clipboard.writeText(value).then(function () {
                that.notify('分享链接已复制');return true;
            }, function () { return manual(); });
        }
        return Promise.resolve(manual());
    },

    shareEntry: function(button) {
        var url=button.getAttribute('data-share-url');
        if (!url) return;
        var absolute=new URL(url, window.location.href);
        var that=this;
        if (button.getAttribute('data-share-protected')!=='1') { this.copyShareText(absolute.href); return; }
        var ready=button.getAttribute('data-share-ready');
        if (ready) {this.copyShareText(new URL(ready,window.location.href).href);return;}
        if (!window.fetch || !window.FormData) {
            this.notify('当前浏览器不支持快速分享，请使用现代浏览器',true); return;
        }
        var csrf=button.getAttribute('data-share-csrf') || '';
        button.disabled=true;
        var recover=new FormData();recover.set('action','share_recover');recover.set('csrf',csrf);
        fetch(absolute.href,{method:'POST',credentials:'same-origin',body:recover,headers:{'Accept':'application/json'}})
        .then(function(response){return response.json().then(function(result){
            if (response.ok && result && result.ok && result.url) return that.copyShareText(new URL(result.url,window.location.href).href);
            if (result && result.code==='needs_password') return that.shareEntryFallback(absolute,csrf);
            throw new Error(result && result.message ? result.message : '无法读取当前浏览器的分享信息');
        });})
        .catch(function(error){that.notify(error.message || '复制分享链接失败',true);})
        .finally(function(){button.disabled=false;});
    },

    shareEntryFallback: function(absolute,csrf) {
        var password=window.prompt('此浏览器尚未保存分享密码，请输入一次访问密码：');
        if (password===null || password==='') return Promise.resolve(false);
        var that=this,form=new FormData();
        form.set('action','share_verify');form.set('csrf',csrf);form.set('password',password);
        return fetch(absolute.href,{method:'POST',credentials:'same-origin',body:form,headers:{'Accept':'application/json'}})
        .then(function(response){return response.json().then(function(result){
            if(!response.ok || !result || !result.ok) throw new Error(result && result.message ? result.message : '密码验证失败');
            absolute.hash='key='+encodeURIComponent(password);
            return that.copyShareText(absolute.href);
        });});
    },

    generateAccessPassword: function(id, button) {
        var input=document.getElementById(id);
        if (!input) return;
        if (!window.crypto || !window.crypto.getRandomValues) {
            this.notify('浏览器不支持安全随机数，请手动设置密码', true); return;
        }
        var chars='abcdefghijklmnopqrstuvwxyz0123456789';
        var password='';
        // Four characters containing both a lowercase letter and a digit.
        for (var i=0;i<50;i++) {
            var bits=new Uint32Array(4);
            window.crypto.getRandomValues(bits);
            password=Array.from(bits, function(v){return chars[v%chars.length];}).join('');
            if (/[a-z]/.test(password) && /[0-9]/.test(password)) break;
        }
        input.value=password;
        input.type='text';
        input.dispatchEvent(new Event('input',{bubbles:true}));
        var selector=document.querySelector('select[name="password_mode"]');
        if (selector && id==='entry-new-password') selector.value='set';
        input.focus();input.select();
        this.notify('已生成 4 位密码，请妥善保存；更长密码更安全');
    },

    /** Progressive enhancement: keep native POST as fallback. Clipboard or URL
     * exceptions after a successful commit must never be shown as save failures. */
    saveEntrySettings: function(event, form) {
        if (!window.fetch || !window.FormData || !window.Promise) return true;
        if (event) event.preventDefault();
        var data, that=this;
        try { data=new FormData(form); } catch(e) {
            this.notify('表单无法读取，请刷新页面后重试',true);return false;
        }
        data.set('ajax','1');
        var button=form.querySelector('button[type="submit"]');
        if (button) {button.disabled=true;button.textContent='正在保存…';}
        var saved=false;
        Promise.resolve(form.thPrepare?form.thPrepare(data):data).then(function(){
            return fetch(form.getAttribute('action')||'entry.php',{method:'POST',body:data,credentials:'same-origin',headers:{'Accept':'application/json'}});
        })
          .then(function(response){return response.text().then(async function(body){
             var result;
             try {result=JSON.parse(body);}catch(e){throw new Error('服务器响应无法解析（HTTP '+response.status+'），修改状态未确认，请先检查留言详情。');}
             if (!response.ok || !result || result.ok!==true) throw new Error(result && result.message ? result.message : '保存失败（HTTP '+response.status+'）');
             if (!/^entry\.php\?id=[a-f0-9]{24}&saved=1$/.test(result.url||'')) throw new Error('服务器已确认保存，但返回的详情地址不正确，请刷新当前留言详情。');
             saved=true;
             if (form.thDone) await form.thDone();
             var next=result.url;
             var go=function(){window.location.assign(next);};
             var password=data.get('password_mode')==='set'?data.get('new_password'):'';
             if (typeof password==='string' && password && /^entry\.php\?id=[a-f0-9]{24}$/.test(result.share_url||'')) {
                // A validated relative link can be built without URL() for older WebKit.
                var path=window.location.href.split('#')[0].split('?')[0];
                var base=path.slice(0,path.lastIndexOf('/')+1);
                var link=base+result.share_url+'#key='+encodeURIComponent(password);
                try {return Promise.resolve(that.copyShareText(link)).then(go,go);}
                catch(copyError) {go();return;}
             }
             go();
          });})
          .catch(function(e){
             if(saved) {that.notify('修改已保存，请返回详情页查看。',false);return;}
             that.notify(e && e.message ? e.message : '网络异常，保存状态尚未确认，请先检查详情页，避免重复提交。',true);
             if(form.thRelease) form.thRelease();
             if(button){button.disabled=false;button.textContent='保存修改';}
          });
        return false;
    },

    /** Use a native date input plus explicit hour/minute selects. */
    setupExpiryPicker: function(selectId, panelId) {
        var selector=document.getElementById(selectId), panel=document.getElementById(panelId);
        if (!selector||!panel)return;
        var inputs=panel.querySelectorAll('input,select');
        function sync(){
            var shown=selector.value==='custom';
            panel.hidden=!shown;
            for(var i=0;i<inputs.length;i++){
                inputs[i].disabled=!shown;
                if(inputs[i].name==='expiry_date') inputs[i].required=shown;
            }
        }
        selector.addEventListener('change',sync);
        sync();
    },

    copyEntry: async function(id, button) {
        var el = document.getElementById(id);
        if (!el) return;
        var text = el.textContent;
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(text);
            } else {
                var helper = document.createElement('textarea');
                helper.value = text;
                helper.style.position = 'fixed'; helper.style.opacity = '0';
                document.body.appendChild(helper);
                helper.select();
                var worked = document.execCommand('copy');
                document.body.removeChild(helper);
                if (!worked) throw new Error('copy failed');
            }
            if (button) {
                var feedback = button.querySelector('.copy-label') || button;
                if (!feedback.copyTimer) feedback.originalText = feedback.textContent;
                window.clearTimeout(feedback.copyTimer);
                feedback.textContent = '已复制';
                feedback.copyTimer = window.setTimeout(function(){
                    feedback.textContent = feedback.originalText;
                    feedback.copyTimer = null;
                }, 1400);
            }
            this.notify('原文已复制');
        } catch(e) { this.notify('复制失败，请手动选中文本复制', true); }
    },

    notify: function(text, error, persistent) {
        var n = document.getElementById('text-toast');
        if (!n) { n = document.createElement('div'); n.id = 'text-toast'; n.setAttribute('role','status'); document.body.appendChild(n); }
        n.setAttribute('aria-live', error ? 'assertive' : 'polite');
        n.textContent = text;
        n.className = error ? 'error show' : 'show';
        if (this.toastTimer) clearTimeout(this.toastTimer);
        if (persistent) return;
        this.toastTimer = setTimeout(function(){ n.className = ''; }, error ? 6500 : 2500);
    },

    confirmSubarea: function(obj) {
		while (document.getElementById('is') != null) {
			document.getElementById('is').id = '';
		}
		obj.id = 'is';
	},

};

/* Submit only the requested action and IDs. Never retry an uncertain write. */
main.manage = function(action, singleId) {
    var form = document.getElementById('mainform');
    if (!form || form.getAttribute('aria-busy') === 'true') return false;
    var boxes = Array.from(form.querySelectorAll('.message-meta input[name="id[]"]'));
    var reply = action === 'reply';
    var id = reply ? form.elements.reply_id.value : singleId;
    var chosen = boxes.filter(function(box) { return id ? box.value === id : box.checked; });
    if (!chosen.length || (reply && !id)) {
        main.notify('请先勾选要操作的留言', true);
        return false;
    }
    if (action === 'area_to' && form.elements.area_to.value === '') {
        main.notify('请先选择目标分类', true);
        return false;
    }
    if (reply && !form.elements.content.value.trim()) {
        main.notify('请填写回复内容', true);
        return false;
    }
    if (action === 'del') {
        var draft = form.elements.reply_id && form.elements.content.value.trim() &&
            chosen.some(function(box) { return box.value === form.elements.reply_id.value; });
        if (!confirm('确定永久删除' + (id ? '这条' : '选中的 ' + chosen.length + ' 条') +
            '留言吗？' + (draft ? '未发送的回复草稿也会被清除。' : '') + '此操作不可撤销。')) return false;
    }
    if (!window.fetch || !window.FormData || !window.DOMParser) {
        if (singleId) boxes.forEach(function(box) { box.checked = box.value === singleId; });
        form.elements.act.value = action;
        main.addSubmitSafe();
        form.submit();
        return false;
    }
    var data = new FormData();
    data.append('act', action);
    data.append('ajax', '1');
    data.append('delete_token', form.elements.delete_token.value);
    data.append('selection_count', String(chosen.length));
    chosen.forEach(function(box) { data.append(reply ? 'reply_id' : 'id[]', box.value); });
    if (reply) data.append('content', form.elements.content.value);
    if (action === 'area_to') data.append('area_to', form.elements.area_to.value);
    main.sendManagement(form, data, chosen);
    return false;
};

main.sendManagement = async function(form, data, chosen) {
    var action = data.get('act');
    var ids = new Set(chosen.map(function(box) { return box.value; }));
    var controller = window.AbortController ? new AbortController() : null;
    var timeout = setTimeout(function() { if (controller) controller.abort(); }, 20000);
    var pending = form.querySelectorAll('button:enabled, input[type="checkbox"]:enabled, textarea:enabled');
    var confirmed = false, received = false;
    form.setAttribute('aria-busy','true');
    pending.forEach(function(el) { el.disabled = true; });
    main.notify(action === 'del' ? '正在删除…' : '正在保存…', false, true);
    try {
        var options = {credentials:'same-origin',cache:'no-store',redirect:'error'};
        if (controller) options.signal = controller.signal;
        var response = await fetch(form.action, Object.assign({}, options, {
            method:'POST', body:data, headers:{Accept:'application/json'}
        }));
        var result = await response.json();
        if (result && result.ok === false) {
            received = true;
            main.notify(result && result.message || '操作未确认，请核对列表', true);
            if (response.status === 409 || (result && result.refresh)) await main.syncArchive(form, options);
            return;
        }
        if (!response.ok || !result || result.ok !== true || result.act !== action || !Array.isArray(result.ids) || result.ids.length !== ids.size ||
            !result.ids.every(function(value) { return ids.has(value); }) || new Set(result.ids).size !== ids.size) {
            throw new Error('Unexpected management result');
        }
        confirmed = true;
        main.notify(result.message);
        if (action !== 'reply') chosen.forEach(function(box) { box.checked = false; });
        var editor = form.querySelector('#replydiv');
        if (editor && (action === 'reply' || (action === 'del' && ids.has(form.elements.reply_id.value)))) {
            editor.hidden = true;
            form.elements.content.value = '';
            form.elements.reply_id.value = '';
            form.appendChild(editor);
        }
        if (action === 'del') {
            chosen.forEach(function(box) { box.closest('.message-card').remove(); });
            if (result.cleanup) main.sweepPhotos();
            var badge = document.querySelector('.archive-total');
            var count = Math.max(0, Number(badge.textContent) - chosen.length);
            badge.textContent = String(count);
            badge.setAttribute('aria-label','共 ' + count + ' 条');
            if (count && !form.querySelector('.archive-pager')) return;
        }
        await main.syncArchive(form, options, action === 'del' ? ids : null);
    } catch (_) {
        // A lost acknowledgement does not imply a failed write. Only read back.
        if (!confirmed && !received) {
            clearTimeout(timeout);
            if (controller) {
                controller = new AbortController();
                options.signal = controller.signal;
                timeout = setTimeout(function() { controller.abort(); }, 5000);
            }
            try {
                await main.syncArchive(form, options);
                main.notify('未收到回执，已重新读取列表，请核对结果', true);
                return;
            } catch (_) { /* Leave cards and drafts intact if offline. */ }
        }
        if (received) main.notify(result.message + ' 列表同步失败，请刷新核对。', true);
        else main.notify(confirmed ? '操作已保存，列表同步失败，请刷新查看' : '未能确认结果，请刷新核对，避免重复提交', true);
    } finally {
        clearTimeout(timeout);
        // Only the required textarea must stay disabled when the editor closes.
        pending.forEach(function(el) { el.disabled = el.tagName === 'TEXTAREA' && !!el.closest('#replydiv[hidden]'); });
        form.removeAttribute('aria-busy');
    }
};

// Refill paginated lists, clamp an empty last page, and reuse server rendering
// for approval, replies and category changes without navigating the whole page.
main.syncArchive = async function(form, options, deleted) {
    var url = new URL(window.location.href);
    url.searchParams.delete('focus');
    url.searchParams.delete('focus_id');
    url.searchParams.set('p', form.dataset.page);
    var response = await fetch(url.href, options);
    if (!response.ok) throw new Error('Archive unavailable');
    var doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    var fresh = doc.querySelector('main #mainform[data-page]');
    if (!fresh || !doc.querySelector('.admin-nav') || !fresh.querySelector('.message-card, .archive-empty'))
        throw new Error('Missing archive');
    if (deleted && Array.from(fresh.querySelectorAll('.message-meta input')).some(function(box) {
        return deleted.has(box.value);
    })) throw new Error('Stale archive response');
    var checked = new Set(Array.from(form.querySelectorAll('.message-meta input:checked'), function(box) { return box.value; }));
    fresh.querySelectorAll('.message-meta input').forEach(function(box) { box.checked = checked.has(box.value); });
    var editor = form.querySelector('#replydiv:not([hidden])');
    if (editor) {
        var replyId = form.elements.reply_id.value;
        var target = fresh.querySelector('#reply_' + replyId);
        var next = fresh.querySelector('#replydiv');
        if (!next) throw new Error('Management session changed');
        // Copy into the new form, leaving the old draft intact if sync fails.
        // Never redirect a draft to another message when its target disappears.
        if (target || form.elements.content.value.trim()) {
            if (target) target.appendChild(next);
            else {
                fresh.prepend(next);
                next.querySelector('legend').textContent = '原留言已不在本页，请先复制回复草稿';
                next.querySelector('button').hidden = true;
            }
            next.hidden = false;
            next.querySelector('[name="reply_id"]').value = replyId;
            var content = next.querySelector('textarea');
            content.value = form.elements.content.value;
            content.disabled = false;
            content.readOnly = !target;
            next.querySelector('#max_words_content').textContent = editor.querySelector('#max_words_content').textContent;
        }
    }
    if (fresh.dataset.page === '1') url.searchParams.delete('p');
    else url.searchParams.set('p', fresh.dataset.page);
    history.replaceState(history.state, '', url.href);
    form.closest('main').replaceWith(fresh.closest('main'));
    main.setupPreviews();
};

/* v1.5.7: opt-in remote image preview and accessible long-entry folding. */
(function() {
    function setupPreviews() {
        document.querySelectorAll('.th-entry-preview[data-preview-limit]').forEach(function(content) {
            var limit=Number(content.getAttribute('data-preview-limit'));
            if (!Number.isFinite(limit) || limit < 120) return;
            var toggle=content.nextElementSibling;
            if (!toggle || !toggle.classList.contains('th-expand-entry')) return;
            if (content.scrollHeight <= limit+8) return;
            content.style.setProperty('--th-preview-limit',limit+'px');
            content.classList.add('is-collapsed');
            toggle.hidden=false;
            toggle.addEventListener('click',function() {
                var collapsed=content.classList.toggle('is-collapsed');
                toggle.textContent=collapsed?'展开全文':'收起内容';
                toggle.setAttribute('aria-expanded',String(!collapsed));
            });
        });
    }
    main.setupPreviews = setupPreviews;
    if (typeof document.addEventListener !== 'function') return;
    document.addEventListener('click',function(e) {
        var button=e.target.closest && e.target.closest('.md-load-image');
        if (!button) return;
        var wrapper=button.closest('.md-external-image');
        var url=wrapper && wrapper.getAttribute('data-image-url');
        if (!url || !/^https:\/\/[^\s]+$/i.test(url)) return;
        var image=document.createElement('img');
        image.loading='lazy';image.decoding='async';image.referrerPolicy='no-referrer';
        image.alt=(wrapper.querySelector('.md-image-description')||{}).textContent || '外部图片';
        image.addEventListener('error',function(){image.remove();button.hidden=false;});
        button.hidden=true;wrapper.appendChild(image);image.src=url;
    });
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',setupPreviews);
    else setupPreviews();
})();

/* Private attachments: the editor stores a stable reference only. */
(function() {
    if (typeof document.addEventListener !== 'function') return;
    const media = 'run.php?media=';
    async function command(action, fields={}, proof='') {
        const r = await fetch('admin.php?media='+action, {method:'POST',credentials:'same-origin',
            body:JSON.stringify({action,fields,proof}),
            headers:{'X-TxtHarbor':'settings','Content-Type':'application/json; charset=UTF-8'},
            cache:'no-store',redirect:'error'});
        const json = await r.json().catch(()=>null);
        if (!r.ok || !json || !json.ok) {
            const error=new Error(json?.message || '设置接口响应异常（HTTP '+r.status+'），请检查站点缓存和访问规则');
            error.code=json?.code;error.status=r.status;
            throw error;
        }
        if (action==='session') json.cacheOK=/no-store/i.test(r.headers.get('cache-control')||'') && !/^(hit|stale)$/i.test(r.headers.get('cf-cache-status')||'');
        return json;
    }
    async function settingsSession() {
        const session=await command('session');
        if (!/^[0-9a-f]{64}$/.test(session.settingsProof||'') || !/^[0-9a-f]{64}$/.test(session.csrf||''))
            throw new Error('图片设置组件版本不一致，请刷新后台并检查站点缓存');
        return session;
    }
    main.sweepPhotos = async function() {
        try {
            const session=await settingsSession();
            while ((await command('sweep',{},session.settingsProof)).more) { /* drain bounded server batches */ }
        } catch (_) { /* The server keeps the retry queue. */ }
    };
    const refPattern = /!\[[^\]\n]{0,180}\]\(th(-local)?:([a-f0-9]{32})\)/gu;
    function uid() {
        return Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('');
    }
    function makeButton(label,fn,css='') {
        const btn=document.createElement('button');
        btn.type='button';btn.textContent=label;btn.onclick=fn;btn.className=css;
        return btn;
    }
    function composer(form) {
        const box=form.querySelector('.photo-picker'), text=form.elements.content;
        const rows=new Map(), files=new Map(), sent=new Map();
        const list=box?.querySelector('.photo-list'), input=box?.querySelector('input');
        const limit=Number(box?.dataset.count), max=Number(box?.dataset.mb);
        let uploading=false, active=null;
        const refs=()=>new Map(Array.from(text.value.matchAll(refPattern),m=>[m[2],!!m[1]]));
        function changed() { text.dispatchEvent(new Event('input',{bubbles:true})); }
        function move(id,by) {
            const keys=[...refs().keys()], other=keys[keys.indexOf(id)+by];
            if (!other || uploading) return;
            text.value=text.value.replace(refPattern,(token,local,key)=>{
                if (key!==id && key!==other) return token;
                const dest=key===id?other:id;
                return token.slice(0,token.lastIndexOf('(th'))+(refs().get(dest)?'(th-local:':'(th:')+dest+')';
            });
            changed();
            rows.get(id)?.querySelector(by<0?'.photo-earlier':'.photo-later')?.focus();
        }
        function render() {
            if (!box) return;
            const ids=refs();
            for (const [id,row] of rows) {
                if (ids.has(id) && row.local===ids.get(id)) continue;
                if (row.preview) URL.revokeObjectURL(row.preview);
                row.remove();rows.delete(id);
                if (!ids.has(id)) {files.delete(id);sent.delete(id);}
            }
            let i=0;
            ids.forEach((local,id)=>{
                let row=rows.get(id);
                if (!row) {
                    row=document.createElement('div');row.className='photo-row';row.local=local;
                    const img=document.createElement('img');img.alt='';
                    const label=document.createElement('span');
                    if (local) {
                        const file=files.get(id);
                        if (file) {
                            row.preview=URL.createObjectURL(file);
                            img.src=row.preview;label.textContent='待提交';
                        } else label.textContent='请重新选图';
                    } else {
                        img.src=media+'view&small=1&photo='+id;label.textContent='已添加';
                    }
                    const left=makeButton('←',()=>move(id,-1),'photo-earlier');
                    const right=makeButton('→',()=>move(id,1),'photo-later');
                    left.setAttribute('aria-label','图片前移');right.setAttribute('aria-label','图片后移');
                    const retry=makeButton('重试',()=>form.requestSubmit(),'photo-retry');
                    const cancel=makeButton('取消上传',()=>active?.abort(),'photo-cancel');
                    retry.hidden=cancel.hidden=true;
                    const del=makeButton('×',()=>{
                        if (uploading) return;
                        text.value=text.value.replace(refPattern,(all,_,key)=>key===id?'':all);changed();
                    },'photo-remove');
                    del.setAttribute('aria-label','移除图片');
                    row.append(img,label,left,right,retry,cancel,del);rows.set(id,row);
                }
                row.querySelector('.photo-earlier').disabled=i===0;
                row.querySelector('.photo-later').disabled=i===ids.size-1;
                if (list.children[i]!==row) list.insertBefore(row,list.children[i]||null);
                i++;
            });
        }
        function enqueue(batch) {
            if (uploading) return;
            for (const file of batch) {
                if (!/^image\/(png|jpeg|webp)$/.test(file.type)) {main.notify('仅支持 JPG、PNG 和 WebP',true);continue;}
                if (file.size>max*1048576) {main.notify('单张不能超过 '+Number(max.toFixed(2))+' MB',true);continue;}
                if (refs().size>=limit) {main.notify('每条最多 '+limit+' 张图片',true);break;}
                const id=uid(),pos=text.selectionEnd;
                files.set(id,file);
                const before=pos && text.value[pos-1]!=='\n'?'\n':'';
                text.setRangeText(before+'![图片](th-local:'+id+')\n',pos,pos,'end');
                changed();
            }
        }
        if (box) {
            box.querySelector('.photo-choose').onclick=()=>input.click();
            input.onchange=()=>{enqueue(Array.from(input.files));input.value='';};
            form.addEventListener('paste',e=>{
                if (e.target!==text) return;
                const batch=Array.from(e.clipboardData?.files||[]);
                if (batch.length) {e.preventDefault();enqueue(batch);}
            });
            form.addEventListener('dragover',e=>{
                if (Array.from(e.dataTransfer.types).includes('Files')) {e.preventDefault();box.classList.add('over');}
            });
            form.addEventListener('dragleave',e=>{if (!form.contains(e.relatedTarget)) box.classList.remove('over');});
            form.addEventListener('drop',e=>{
                box.classList.remove('over');
                if (e.dataTransfer.files.length) {e.preventDefault();enqueue(e.dataTransfer.files);}
            });
            text.addEventListener('input',render);
            render();
        }
        function upload(id) {
            const row=rows.get(id),file=files.get(id);
            if (!row || !file) throw new Error('未找到本机图片，请移除后重新选择');
            const label=row.querySelector('span'),cancel=row.querySelector('.photo-cancel');
            const retry=row.querySelector('.photo-retry');
            retry.hidden=true;cancel.hidden=false;row.classList.remove('failed');
            label.textContent='正在上传';
            return new Promise((resolve,reject)=>{
                const data=new FormData();
                data.append('image',file);data.append('csrf',box.dataset.token);
                const x=active=new XMLHttpRequest();
                x.open('POST',media+'upload');x.responseType='json';x.timeout=90000;
                x.upload.onprogress=e=>{
                    if (e.lengthComputable) label.textContent=e.loaded===e.total?'正在存入云端':Math.round(e.loaded*100/e.total)+'%';
                };
                x.onload=()=>x.status===200 && x.response?.ok && /^[a-f0-9]{32}$/.test(x.response.id)
                    ?resolve(x.response.id):reject(new Error(x.response?.message || '上传失败，请检查大小和存储配置'));
                x.onerror=x.ontimeout=()=>reject(new Error('连接中断，未收到上传结果'));
                x.onabort=()=>reject(new Error('已取消上传，图片仍在本机'));
                x.send(data);
            }).then(key=>{
                label.textContent='已上传';sent.set(id,key);
            }).catch(error=>{
                label.textContent=error.message;retry.hidden=false;row.classList.add('failed');throw error;
            }).finally(()=>{active=null;cancel.hidden=true;});
        }
        // Build a transient request body. Cloud IDs are never written over local draft markers.
        let enabled=[];
        form.thRelease=()=>{
            uploading=false;
            enabled.forEach(el=>el.disabled=false);enabled=[];
            render();
        };
        form.thPrepare=async data=>{
            const ids=refs();
            if (form.thPasswordRequired && !data.get('access_password') && data.get('password_mode')!=='set' &&
                !confirm('这份草稿原来设置过密码，浏览器没有保存密码。确定按现在的设置提交吗？')) throw new Error('请重新填写密码');
            if (box && ids.size>limit) throw new Error('每条最多 '+limit+' 张图片');
            if (uploading) throw new Error('请等待当前提交完成');
            uploading=true;
            enabled=Array.from(form.querySelectorAll('button:enabled:not(.photo-cancel),input:enabled,select:enabled,textarea:enabled'));
            enabled.forEach(el=>el.disabled=true);
            for (const [id,local] of ids) if (local && !sent.has(id)) await upload(id);
            const body=String(data.get('content')).replace(refPattern,(token,local,id)=>
                local && sent.has(id) ? token.replace('(th-local:'+id+')','(th:'+sent.get(id)+')') : token);
            if (body.includes('(th-local:')) throw new Error('本机图片引用不完整，请重新添加');
            data.set('content',body);
            return data;
        };
        form.addEventListener('submit',e=>{
            if (uploading) {e.preventDefault();e.stopImmediatePropagation();}
        },true);
        drafts(form,files,changed);
    }
    // One document per tab. Only user content, selected options and File objects are stored.
    // Never serialize FormData, passwords, captcha values or session tokens into IndexedDB.
    function drafts(form,files,changed) {
        const revision=form.elements.revision?.value||'';
        const scope=location.pathname+(revision?'?id='+new URL(location.href).searchParams.get('id'):'');
        const bar=document.createElement('div');bar.className='draft-bar';
        const note=document.createElement('small'),actions=document.createElement('div');
        const text=form.elements.content;
        const root=text.closest('label')||text.closest('.field-block');
        root.after(bar);bar.append(note,actions);
        const fields=['subject','content','posttype','expiry','expiry_date','expiry_hour','expiry_minute','pinned'];
        const ttl=7*86400000;
        let db,timer,closed=false,dirty=false,id=uid(),revisionAtSave=revision;
        const request=(mode,op)=>new Promise((resolve,reject)=>{
            const tx=db.transaction('drafts',mode),req=op(tx.objectStore('drafts'));
            tx.oncomplete=()=>resolve(req.result);
            tx.onabort=tx.onerror=()=>reject(tx.error||new Error('本机存储不可用'));
        });
        function fail(){note.textContent='浏览器存储不可用或空间不足，请保留此页面';}
        function remove(key) {return request('readwrite',store=>store.delete(key));}
        function persist() {
            clearTimeout(timer);
            if (closed || !dirty || !db) return;
            dirty=false;
            const values={};
            for (const key of fields) {
                const el=form.elements.namedItem(key);
                if (el) values[key]=key==='pinned'?el.checked:el.value;
            }
            const protectedDraft=form.thPasswordRequired || !!form.elements.access_password?.value || form.elements.password_mode?.value==='set';
            const row={id,scope,revision:revisionAtSave,time:Date.now(),values,files:[...files],protectedDraft};
            const empty=!values.content && !values.subject && !files.size && !revision;
            (empty?remove(id):request('readwrite',store=>store.put(row))).then(()=>{
                if (!closed && !dirty) note.textContent=empty?'草稿仅存本机':'已存本机 · 7 天内可恢复';
            }).catch(fail);
        }
        function schedule() {
            dirty=true;clearTimeout(timer);
            timer=setTimeout(persist,260);
        }
        function offer(row) {
            const line=document.createElement('span');
            const changedEntry=row.revision!==revision;
            const when=new Date(row.time).toLocaleString('zh-CN',{month:'numeric',day:'numeric',hour:'2-digit',minute:'2-digit'});
            line.append(when+' · '+(row.files.length?row.files.length+' 张图':'文字')+(changedEntry?' · 留言已更新':''));
            const recover=makeButton('恢复',()=>{
                if (dirty || text.value!==text.defaultValue || form.elements.subject?.value!==form.elements.subject?.defaultValue) {
                    if (!confirm('要用所选草稿替换当前输入吗？')) return;
                    persist();
                }
                if (row.files.length && !form.querySelector('.photo-picker')) {main.notify('当前无法上传，请在恢复上传权限后再恢复草稿',true);return;}
                if (changedEntry && !confirm('留言已更新。可以恢复旧草稿进行对照，保存前需要在最新编辑页手动合并。继续吗？')) return;
                id=row.id;revisionAtSave=row.revision;
                if (form.elements.revision) form.elements.revision.value=row.revision;
                files.clear();row.files.forEach(([key,file])=>files.set(key,file));
                for (const [key,val] of Object.entries(row.values)) {
                    if (!fields.includes(key)) continue;
                    const el=form.elements.namedItem(key);
                    if (!el) continue;
                    if (key==='pinned') el.checked=val;
                    else if (key==='posttype') {
                        const option=Array.from(form.querySelectorAll('[name=posttype]')).find(i=>i.value===val);
                        if (option && option.type==='radio') {option.checked=true;main.confirmSubarea(option.closest('label'));}
                    } else el.value=val;
                }
                form.thPasswordRequired=row.protectedDraft;
                form.elements.expiry?.dispatchEvent(new Event('change'));
                form.elements.subject?.dispatchEvent(new Event('input'));
                changed();line.remove();
                if (row.protectedDraft) main.notify('草稿未保存密码，请重新填写',true);
            },'tool-button');
            const discard=makeButton('删除',async()=>{
                if (!confirm('删除这份本机草稿和其中的本机图片？')) return;
                try {await remove(row.id);line.remove();} catch (_) {fail();}
            },'tool-button');
            line.append(recover,discard);actions.append(line);
        }
        note.textContent='草稿仅存本机 · 不保存密码';
        form.addEventListener('input',schedule);
        form.addEventListener('change',schedule);
        window.addEventListener('pagehide',persist);
        document.addEventListener('visibilitychange',()=>{if (document.hidden) persist();});
        form.thDone=async()=>{
            closed=true;clearTimeout(timer);
            if (db) try {await remove(id);} catch (_) {fail();}
        };
        try {
            const open=indexedDB.open('TxtHarbor-editor',1);
            open.onupgradeneeded=()=>{
                const store=open.result.createObjectStore('drafts',{keyPath:'id'});
                store.createIndex('scope','scope');store.createIndex('time','time');
            };
            open.onerror=open.onblocked=fail;
            open.onsuccess=async()=>{
                db=open.result;
                db.onversionchange=()=>db.close();
                try {
                    const expired=await request('readonly',store=>store.index('time').getAllKeys(IDBKeyRange.upperBound(Date.now()-ttl)));
                    for (const key of expired) await remove(key);
                    const rows=await request('readonly',store=>store.index('scope').getAll(scope));
                    rows.sort((a,b)=>b.time-a.time).filter(r=>r.id!==id).forEach(offer);
                    persist();
                } catch (_) {fail();}
            };
        } catch (_) {fail();}
    }

    function inventory(root) {
        const get=s=>root.querySelector(s),out=get('output'),filter=get('[data-filter]');
        const tiles=get('[data-photos]'),manual=get('[data-manual]'),audit=get('[data-audit-result]');
        const prev=get('[data-back]'),next=get('[data-forward]');
        let current=1, busy=false;
        function describe(message,error=false) {
            out.className=error?'capacity-alert':'';
            out.textContent=message;
        }
        async function run(fn) {
            if (busy) return;
            busy=true;root.setAttribute('aria-busy','true');filter.disabled=true;describe('正在处理…');
            try {
                const session=await settingsSession();
                const send=(op,fields={})=>command(op,fields,session.settingsProof);
                await fn(send);
            } catch (e) {describe(e.message,true);}
            finally {busy=false;filter.disabled=false;root.removeAttribute('aria-busy');}
        }
        function entryLink(id,label) {
            const a=document.createElement('a');
            a.href='entry.php?id='+encodeURIComponent(id);a.textContent=label;a.target='_blank';a.rel='noopener';return a;
        }
        async function check(send,row) {
            const status=row.querySelector('output');
            status.textContent='核验中…';
            try {
                const result=await send('inspect',{id:row.dataset.id});
                status.className='';status.textContent=result.message;
            } catch(e) {status.className='capacity-alert';status.textContent=e.message;throw e;}
        }
        function tile(item) {
            const row=document.createElement('article');row.dataset.id=item.id;
            const info=document.createElement('div'),small=document.createElement('small');
            info.append(item.entry?entryLink(item.entry,item.title):item.title);
            small.textContent=[item.provider,item.time,formatSize(item.bytes),item.original?'含原图':'仅大图'].join(' · ');
            info.append(small);
            if (item.entry) {
                const link=document.createElement('a');
                link.className='photo-open';link.textContent='预览';
                link.href=media+'view&photo='+item.id;
                row.append(link);
            }
            row.append(info,makeButton('核验',()=>run(async send=>{await check(send,row);describe('');})),document.createElement('output'));
            return row;
        }
        function manualJob(r) {
            const row=document.createElement('div');
            row.textContent=r.provider+' · 需核实 '+r.path+' ';
            const resolve=method=>run(async send=>{
                const reply=await send('resolve',{id:r.id,method,path:r.path});
                if (method==='retry') await main.sweepPhotos();
                await load(send);describe(reply.message);
            });
            if (r.retry) row.append(makeButton('重试清理',()=>resolve('retry')));
            row.append(makeButton('已在云端清除',()=>{
                if (confirm('请先在原存储空间确认对应文件已不存在。继续将解除本站的容量预留，无法撤销。')) resolve('confirmed-absent');
            }));
            return row;
        }
        async function load(send,page=current) {
            const r=await send('library',{page:String(page),provider:filter.value});
            current=r.page;
            get('[data-inventory]').textContent=r.count+' 张 · 待清理 '+r.waiting;
            manual.replaceChildren(...r.manual.map(manualJob));
            tiles.replaceChildren(...r.list.map(tile));
            if (!r.count) tiles.append('还没有图片');
            get('[data-page]').textContent=current+' / '+r.pages;
            prev.disabled=current===1;next.disabled=current===r.pages;
            get('[data-inspect-page]').disabled=!r.count;
            describe('');
        }
        get('[data-audit]').onclick=()=>run(async send=>{
            const data=await send('audit');
            audit.replaceChildren();
            describe('残留 '+data.unused+' 张 · '+data.missing.length+' 条留言缺少图片记录');
            data.missing.forEach(id=>audit.append(entryLink(id,'查看留言 '+id.slice(0,8))));
            if (data.unused) audit.append(makeButton('清理已无引用的图片',()=>{
                if (!confirm('将重新核对并删除 '+data.unused+' 张无留言引用的云端图片及预览。此操作不可撤销，继续吗？')) return;
                run(async send=>{
                    const result=await send('reconcile',{snapshot:data.proof});
                    audit.replaceChildren();await main.sweepPhotos();await load(send);describe(result.message);
                });
            }));
        });
        get('[data-inspect-page]').onclick=()=>{
            if (!confirm('逐张读取本页原图和预览图核验完整性，将消耗云端读取额度。继续吗？')) return;
            run(async send=>{
                let n=0,bad=0;
                for (const row of tiles.querySelectorAll('article')) {
                    if (root.hidden) break;
                    try {await check(send,row);}
                    catch (e) {if (e.status!==422) throw e; bad++;}
                    describe('已核验 '+(++n)+' 张 · 异常 '+bad+' 张');
                }
            });
        };
        get('[data-reindex]').onclick=()=>run(async send=>{
            const result=await send('reindex');describe(result.message);
        });
        get('[data-clean]').onclick=()=>run(async send=>{
            let r;
            do {r=await send('clean');} while (r.more);
            await load(send);describe(r.message);
        });
        prev.onclick=()=>run(send=>load(send,current-1));
        next.onclick=()=>run(send=>load(send,current+1));
        filter.onchange=()=>run(send=>load(send,1));
        return ()=>run(send=>load(send));
    }

    function settings(shell) {
        const load=inventory(shell.querySelector('[data-section=library]'));
        shell.querySelector('[data-runtime]').onclick=async()=>{
            const msg=shell.querySelector('[data-check-message]');
            msg.textContent='检测中…';
            try {
                const session=await settingsSession();
                msg.textContent=session.cacheOK?'已登录 · 本次响应禁止缓存':'已登录 · 请检查缓存规则';
            } catch (e) {msg.textContent=e.message;}
        };
        function panel(name) {
            if (name==='library') load();
            shell.querySelectorAll('[data-panel]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.panel===name)));
            shell.querySelectorAll('[data-section]').forEach(section=>section.hidden=section.dataset.section!==name);
        }
        panel(['#images','#library'].includes(location.hash)?location.hash.slice(1):'site');
        shell.querySelectorAll('[data-panel]').forEach(b=>b.onclick=()=>{
            panel(b.dataset.panel);
            history.replaceState(null,'','#'+b.dataset.panel);
        });
        const categories=document.getElementById('categories');
        const site=document.getElementById('mainform');
        site.addEventListener('invalid',e=>{if(e.target.closest('details')) e.target.closest('details').open=true;},true);
        document.getElementById('add-category').onclick=()=>{
            if (categories.children.length>=10) {main.notify('最多 10 个分类',true);return;}
            const span=document.createElement('span');
            span.innerHTML='<input name="add_area[]" maxlength="30" aria-label="分类名"><button type="button" aria-label="删除分类">×</button>';
            categories.append(span);span.firstChild.focus();
        };
        categories.onclick=e=>{if (e.target.matches('button')) e.target.parentElement.remove();};
        const form=document.getElementById('photo-settings');
        if (!form) return;
        const out=form.querySelector('output'), provider=form.elements.provider;
        function choose() {
            for (const box of form.querySelectorAll('[data-cloud]')) {
                box.hidden=box.dataset.cloud!==provider.value;
                box.querySelectorAll('input,select').forEach(i=>i.disabled=box.hidden);
            }
            out.textContent='';
        }
        provider.onchange=choose;choose();
        if (form.dataset.sweep==='1') main.sweepPhotos();
        form.addEventListener('invalid',e=>{
            for(let el=e.target.closest('details');el;el=el.parentElement.closest('details')) el.open=true;
        },true);
        let running=false,dirty=false;
        form.oninput=()=>{dirty=true;};
        const paste=form.querySelector('[data-r2-paste]'),feedback=form.querySelector('[data-r2-feedback]');
        const primary=form.querySelector('[type=submit]'), saveOnly=form.querySelector('[data-op=save]');
        function updateAction() {
            const off=form.elements.mode.value==='off';
            primary.textContent=off?'保存设置（关闭上传）':'测试并保存';
            saveOnly.hidden=off;
        }
        updateAction();
        form.elements.mode.addEventListener('change',updateAction);
        paste.oninput=()=>{paste.value='';};
        paste.onpaste=e=>{
            e.preventDefault();
            paste.value='';
            const raw=e.clipboardData?.getData('text/plain') || '';
            // Only labelled S3 fields qualify. The general API token is never a fallback.
            const value=label=>raw.match(new RegExp('(?:^|\\n)\\s*(?:export\\s+)?(?:'+label+')\\s*(?:[:：=]\\s*|\\s+)["\\x27]?([a-zA-Z0-9_+./=-]{5,256})["\\x27]?\\s*(?=\\n|$)','i'))?.[1];
            const key=value('(?:AWS[_ ]+)?Access[_ ]+Key[_ ]+ID|访问密钥\\s*ID|访问密钥标识');
            const secret=value('(?:AWS[_ ]+)?Secret[_ ]+Access[_ ]+Key|机密访问密钥|秘密访问密钥|私有访问密钥|访问密钥机密');
            const account=raw.match(/\b([0-9a-f]{32})\.r2\.cloudflarestorage\.com\b/i)?.[1] || value('Account[_ ]+ID|帐户\\s*ID|账户\\s*ID');
            if (!key || !secret || !/^[\w-]{5,128}$/.test(key) || secret.length<8) {
                feedback.textContent='未识别到两项 S3 密钥，请展开下方手动填写。';
                form.querySelector('.cloud-keys').open=true;
                return;
            }
            form.elements.r2_key.value=key;
            form.elements.r2_secret.value=secret;
            if (/^[a-f0-9]{32}$/i.test(account||'')) form.elements.r2_account.value=account.toLowerCase();
            dirty=true;
            feedback.textContent=form.elements.r2_account.value?'已识别密钥，请核对账户和桶名。':'已识别密钥，请补充账户 ID。';
        };

        async function act(action,b) {
            if (running) return;
            if (['save','test','verify'].includes(action) && !form.reportValidity()) return;
            if (['move','clean'].includes(action) && dirty) {out.textContent='请先保存图片设置';return;}
            if (action==='move' && !confirm('逐张复制并回读校验，通过后清理原空间副本。请保持页面打开，继续吗？')) return;
            const login=form.querySelector('[data-login]');
            login.hidden=true;
            // Nothing from the credential fields is needed for queue operations.
            const fields=action==='move'?{from:b.dataset.from,target:form.dataset.provider}:
                action==='clean'?{}:Object.fromEntries(new FormData(form));
            delete fields.csrf;
            running=true;
            const enabled=form.querySelectorAll('button:enabled, input:enabled, select:enabled');
            enabled.forEach(el=>el.disabled=true);
            out.textContent=['test','verify'].includes(action)?'正在测试上传、读取和删除…':'处理中…';
            out.className='';
            try {
                // Check the same endpoint before sending any credentials. Never replay a write.
                const session=await settingsSession();
                form.elements.csrf.value=session.csrf;
                site.elements.delete_token.value=session.csrf;
                let r,n=0;
                do {
                    r=await command(action,fields,session.settingsProof);
                    if (r.more) out.textContent=action==='move'?'已迁移 '+(++n)+' 张':'正在清理…';
                } while (r.more);
                out.textContent=r.message;
                if (action!=='test') {
                    if (action==='move') await main.sweepPhotos();
                    setTimeout(()=>location.reload(),650);
                    return;
                }
            } catch(e) {login.hidden=e.code!=='session';out.className='capacity-alert';out.textContent=e.message;}
            running=false;enabled.forEach(el=>el.disabled=false);
        }
        form.onsubmit=e=>{e.preventDefault();act(form.elements.mode.value==='off'?'save':'verify');};
        form.querySelectorAll('[data-op]').forEach(b=>b.onclick=()=>act(b.dataset.op,b));
    }
    function formatSize(n) {
        return n>=1048576?(n/1048576).toFixed(1)+' MB':Math.ceil(n/1024)+' KB';
    }
    // Store already-compressed images in a ZIP in the browser. The server never creates
    // a public archive or temporary download URL. Every item uses its normal access check.
    function zipBuilder() {
        const lookup=new Uint32Array(256);
        for (let n=0;n<256;n++) {
            let x=n;
            for (let k=0;k<8;k++) x=(x&1)?(0xedb88320^(x>>>1)):x>>>1;
            lookup[n]=x;
        }
        const chunks=[],directory=[];
        let offset=0,dirBytes=0;
        function header(size) {
            const buffer=new Uint8Array(size), v=new DataView(buffer.buffer);
            return {buffer,short:(i,n)=>v.setUint16(i,n,true),long:(i,n)=>v.setUint32(i,n,true)};
        }
        return {
            async add(name,blob) {
                const bytes=new Uint8Array(await blob.arrayBuffer()),label=new TextEncoder().encode(name);
                let crc=0xffffffff;
                for (const b of bytes) crc=(crc>>>8)^lookup[(crc^b)&255];
                const local=header(30+label.length),central=header(46+label.length);
                local.long(0,0x04034b50);local.short(4,20);local.short(6,0x800);
                local.short(12,33);local.long(14,crc^0xffffffff);
                local.long(18,bytes.length);local.long(22,bytes.length);local.short(26,label.length);
                local.buffer.set(label,30);
                central.long(0,0x02014b50);central.short(4,20);
                central.buffer.set(local.buffer.subarray(4,30),6);
                central.long(42,offset);central.buffer.set(label,46);
                chunks.push(local.buffer,blob);directory.push(central.buffer);
                offset+=local.buffer.length+bytes.length;dirBytes+=central.buffer.length;
            },
            finish() {
                const end=header(22);
                end.long(0,0x06054b50);end.short(8,directory.length);end.short(10,directory.length);
                end.long(12,dirBytes);end.long(16,offset);
                return new Blob([...chunks,...directory,end.buffer],{type:'application/zip'});
            }
        };
    }
    function downloadBlob(blob,name) {
        const link=document.createElement('a'),url=URL.createObjectURL(blob);
        link.href=url;link.download=name;link.hidden=true;
        document.body.append(link);link.click();link.remove();
        setTimeout(()=>URL.revokeObjectURL(url),30000);
    }
    async function fetchImage(url,signal) {
        const response=await fetch(url,{credentials:'same-origin',cache:'no-store',redirect:'error',signal});
        if (response.status===429) throw new Error('读取额度已用完');
        if (response.status===404) throw new Error('图片已失效或无权查看');
        if (!response.ok || !/^image\/(png|jpeg|webp)/i.test(response.headers.get('Content-Type')||''))
            throw new Error('云端读取失败，请重试');
        return response;
    }
    function gestures(stage,img,step) {
        let scale=1,x=0,y=0,start=null,pinch=0,tap=0;
        const points=new Map();
        function paint() {
            const w=Math.max(0,(img.clientWidth*scale-stage.clientWidth)/2);
            const h=Math.max(0,(img.clientHeight*scale-stage.clientHeight)/2);
            x=Math.min(w,Math.max(-w,x));y=Math.min(h,Math.max(-h,y));
            img.style.transform='translate('+x+'px,'+y+'px) scale('+scale+')';
            stage.classList.toggle('zoomed',scale>1);
        }
        const zoom=value=>{scale=Math.max(1,Math.min(5,value));paint();};
        const distance=()=>{
            const [a,b]=points.values();return Math.hypot(a.clientX-b.clientX,a.clientY-b.clientY);
        };
        stage.ondblclick=e=>{if (e.pointerType!=='touch') zoom(scale>1?1:2.5);};
        stage.onwheel=e=>{e.preventDefault();zoom(scale+(e.deltaY<0 ? .3 : -.3));};
        stage.onpointerdown=e=>{
            if (e.button!==0) return;
            stage.setPointerCapture(e.pointerId);points.set(e.pointerId,e);
            if (points.size===1) start=e;
            else {pinch=distance()/scale;start=null;tap=0;}
        };
        stage.onpointermove=e=>{
            const old=points.get(e.pointerId);if (!old) return;
            points.set(e.pointerId,e);
            if (points.size>=2 && pinch) zoom(distance()/pinch);
            else if (scale>1) {x+=e.clientX-old.clientX;y+=e.clientY-old.clientY;paint();}
        };
        stage.onpointercancel=e=>{points.delete(e.pointerId);start=null;};
        stage.onpointerup=e=>{
            points.delete(e.pointerId);
            if (points.size || !start) return;
            const dx=e.clientX-start.clientX,dy=e.clientY-start.clientY;
            start=null;
            if (scale===1 && Math.abs(dx)>45 && Math.abs(dx)>1.5*Math.abs(dy)) step(dx<0?1:-1);
            else if (e.pointerType==='touch' && Math.hypot(dx,dy)<10) {
                if (Date.now()-tap<320) {zoom(scale>1?1:2.5);tap=0;}
                else tap=Date.now();
            }
        };
        return delta=>zoom(delta?scale+delta:1);
    }
    document.addEventListener('click',e=>{
        const a=e.target.closest?.('.photo-open');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || !window.HTMLDialogElement) return;
        e.preventDefault();
        const group=a.closest('.entry-content');
        const urls=[...new Set(group?Array.from(group.querySelectorAll('.photo-open'),link=>link.href):[a.href])];
        let index=urls.indexOf(a.href),preview,request,transfer;
        const dialog=document.createElement('dialog');
        dialog.className='photo-viewer';dialog.setAttribute('aria-label','图片预览');
        dialog.innerHTML='<div class="photo-tools"><span role="status"></span>'+
            '<a class="photo-download" download hidden><span></span></a></div>'+
            '<div class="photo-stage"><img hidden draggable="false" alt="留言大图"></div><div class="photo-nav"></div>';
        const img=dialog.querySelector('img'), stage=img.parentElement,tools=dialog.querySelector('.photo-tools');
        const status=tools.querySelector('[role=status]'),download=tools.querySelector('a'),nav=dialog.querySelector('.photo-nav');
        const counter=document.createElement('span');
        const step=by=>{if (!transfer && urls.length>1){index=(index+by+urls.length)%urls.length;show();}};
        const zoom=gestures(stage,img,step);
        function control(icon,label,fn) {
            const button=makeButton(icon,fn);button.title=label;button.setAttribute('aria-label',label);return button;
        }
        const close=control('×','关闭大图',()=>dialog.close());close.autofocus=true;tools.append(close);
        if (urls.length>1) nav.append(control('‹','上一张',()=>step(-1)),counter,control('›','下一张',()=>step(1)));
        nav.append(control('−','缩小',()=>zoom(-.5)),control('＋','放大',()=>zoom(.5)),control('复位','还原缩放',()=>zoom(0)));
        const all=makeButton('全部打包',()=>save(true),'photo-all');
        all.title='下载本条全部原图，旧图使用大图';
        if (urls.length>1) nav.append(all);
        const target=i=>{const url=new URL(urls[i]);url.searchParams.set('media','download');return url;};
        const retry=makeButton('重试',()=>show());retry.hidden=true;nav.append(retry);
        async function save(batch) {
            if (transfer) return;
            transfer=new AbortController();all.disabled=true;
            const prev=status.textContent;
            try {
                const bundle=batch?zipBuilder():null;
                const list=batch?urls.map((_,i)=>i):[index];
                for (const [j,i] of list.entries()) {
                    status.textContent='下载中 '+(j+1)+' / '+list.length;
                    const res=await fetchImage(target(i),transfer.signal);
                    const file=res.headers.get('content-disposition')?.match(/filename="(TxtHarbor-[a-f0-9]{12}-(?:original|preview)\.(?:jpg|png|webp))"/)?.[1];
                    if (!file) throw new Error('下载响应异常，请重试');
                    const blob=await res.blob();
                    if (!dialog.open) return;
                    if (bundle) await bundle.add(String(j+1).padStart(2,'0')+'-'+file,blob);
                    else downloadBlob(blob,file);
                }
                if (bundle && dialog.open) downloadBlob(bundle.finish(),'TxtHarbor-images.zip');
                status.textContent=prev;
            } catch (err) {if (dialog.open) status.textContent=err.message||'下载失败，请重试';}
            finally {transfer=null;all.disabled=false;}
        }
        download.onclick=event=>{event.preventDefault();save(false);};
        dialog.onkeydown=event=>{
            if (event.key==='ArrowLeft') step(-1);
            if (event.key==='ArrowRight') step(1);
            if (event.key==='+' || event.key==='=') zoom(.5);
            if (event.key==='-') zoom(-.5);
        };
        dialog.onclick=event=>{if (event.target===dialog) dialog.close();};
        dialog.onclose=()=>{
            request?.abort();transfer?.abort();if (preview) URL.revokeObjectURL(preview);
            dialog.remove();a.focus({preventScroll:true});
        };
        async function show() {
            request?.abort();request=new AbortController();
            const signal=request.signal;
            if (preview) {URL.revokeObjectURL(preview);preview=null;}
            img.hidden=download.hidden=retry.hidden=true;img.removeAttribute('src');zoom(0);
            counter.textContent=(index+1)+' / '+urls.length;
            status.textContent='加载中…';
            try {
                const response=await fetchImage(urls[index],signal);
                const blob=await response.blob();
                if (signal.aborted || !dialog.open) return;
                preview=URL.createObjectURL(blob);img.src=preview;
                await img.decode();
                if (signal.aborted || !dialog.open) return;
                img.hidden=false;
                const original=response.headers.get('X-Photo-Variant')==='original';
                const format=response.headers.get('X-Photo-Format')?.toUpperCase();
                const bytes=Number(response.headers.get('X-Photo-Bytes'));
                status.textContent=[format,bytes>0?formatSize(bytes):''].filter(Boolean).join(' · ');
                download.href=target(index).href;download.firstChild.textContent=original?'下载原图':'下载大图';
                download.title=original?'保存上传时的原文件':'旧图片只保存了 WebP 大图';
                download.hidden=false;
            } catch (err) {
                if (!signal.aborted && dialog.open) {status.textContent=err.message||'加载失败';retry.hidden=false;}
            }
        }
        document.body.append(dialog);dialog.showModal();show();
    });

    document.addEventListener('DOMContentLoaded',()=>{
        document.querySelectorAll('.composer-page form#mainform,form.entry-settings').forEach(composer);
        const sweep=document.querySelector('[data-photo-sweep="1"]');
        if (sweep) main.sweepPhotos();
        const shell=document.querySelector('.settings-shell');
        if (shell) settings(shell);
    });
})();
