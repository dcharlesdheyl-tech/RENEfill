// Customer login / register: adds links to the top menu, a popup form, prefilled checkout and "My orders".
(function(){
if(window.__authLoaded)return;window.__authLoaded=true;
var $=function(s){return document.querySelector(s)};
var user=null,poll=null;
var css=document.createElement('link');css.rel='stylesheet';css.href='auth.css';document.head.appendChild(css);

function api(url,body){
 var o=body?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}:{};
 return fetch(url,o).then(function(r){return r.text().then(function(t){
  var j;try{j=JSON.parse(t)}catch(e){throw new Error('Server error. Open the page through XAMPP (http://localhost/...).')}
  if(!r.ok)throw new Error(j.error||'Request failed');return j})});
}

// Staff and admins belong on their own dashboard. 'rene_landed' makes this happen once per visit,
// so they can still open the customer pages from the dashboard menu.
function landed(v){try{if(v===undefined)return sessionStorage.getItem('rene_landed');if(v)sessionStorage.setItem('rene_landed','1');else sessionStorage.removeItem('rene_landed')}catch(e){}}
function goDash(){landed(true);location.href=user.role==='admin'?'admin.php':'staff.php'}

// Popup
var dlg=document.createElement('dialog');dlg.id='authDlg';dlg.setAttribute('aria-labelledby','authTitle');
dlg.innerHTML='<div class="auth-head"><h3 id="authTitle">Log in</h3><button type="button" class="auth-x" aria-label="Close">×</button></div>'+
'<div class="auth-tabs"><button type="button" data-tab="login" class="on">Log in</button><button type="button" data-tab="register">Register</button></div>'+
'<form id="loginForm" novalidate><label for="lg-phone">Mobile number</label><input id="lg-phone" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX">'+
'<label for="lg-pass">Password</label><input id="lg-pass" type="password" autocomplete="current-password"><p class="err" role="alert"></p><button class="btn" type="submit">Log in</button></form>'+
'<form id="regForm" novalidate hidden><label for="rg-name">Full name</label><input id="rg-name" autocomplete="name">'+
'<label for="rg-phone">Mobile number</label><input id="rg-phone" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX">'+
'<label for="rg-addr">Delivery address</label><textarea id="rg-addr" rows="2" autocomplete="street-address"></textarea>'+
'<label for="rg-pass">Password (6 or more characters)</label><input id="rg-pass" type="password" autocomplete="new-password">'+
'<label for="rg-pass2">Confirm password</label><input id="rg-pass2" type="password" autocomplete="new-password">'+
'<p class="err" role="alert"></p><button class="btn" type="submit">Create account</button></form>';
document.body.appendChild(dlg);

function tab(t){
 dlg.querySelectorAll('.auth-tabs button').forEach(function(b){b.classList.toggle('on',b.dataset.tab===t)});
 $('#loginForm').hidden=t!=='login';$('#regForm').hidden=t!=='register';
 $('#authTitle').textContent=t==='login'?'Log in':'Create an account';
 dlg.querySelectorAll('.err').forEach(function(e){e.textContent=''});
}
function open(t){tab(t);if(!dlg.open)dlg.showModal();(t==='login'?$('#lg-phone'):$('#rg-name')).focus()}
dlg.querySelector('.auth-x').onclick=function(){dlg.close()};
dlg.addEventListener('click',function(e){if(e.target===dlg)dlg.close()});
dlg.querySelectorAll('.auth-tabs button').forEach(function(b){b.onclick=function(){tab(b.dataset.tab)}});

function submit(form,url,body,btnText){
 var err=form.querySelector('.err'),btn=form.querySelector('button[type=submit]');
 btn.disabled=true;err.textContent='';
 api(url,body).then(function(r){user=r.user;dlg.close();form.reset();render();if(user.role!=='customer'){goDash();return}toast('Welcome, '+user.name.split(' ')[0]+'.')})
 .catch(function(e){err.textContent=e.message}).then(function(){btn.disabled=false});
}
$('#loginForm').addEventListener('submit',function(e){
 e.preventDefault();
 submit(e.target,'api/auth.php?action=login',{phone:$('#lg-phone').value,password:$('#lg-pass').value});
});
$('#regForm').addEventListener('submit',function(e){
 e.preventDefault();
 if($('#rg-pass').value!==$('#rg-pass2').value){e.target.querySelector('.err').textContent='The two passwords do not match.';return}
 submit(e.target,'api/auth.php?action=register',{name:$('#rg-name').value,phone:$('#rg-phone').value,address:$('#rg-addr').value,password:$('#rg-pass').value});
});

function toast(m){var t=$('#toast');if(!t)return;t.textContent=m;t.classList.add('show');clearTimeout(t._t);t._t=setTimeout(function(){t.classList.remove('show')},3000)}

// Top menu
var menu=document.querySelector('nav div');
function link(text,href,fn){
 var a=document.createElement('a');a.textContent=text;a.href=href;a.className='keep';a.setAttribute('data-auth','1');
 if(fn)a.addEventListener('click',function(e){e.preventDefault();fn()});
 menu.appendChild(a);
}

// My orders (inside the Track section)
var box=document.createElement('div');box.className='my-orders';box.hidden=true;
var tb=document.querySelector('.track-box');tb.parentNode.insertBefore(box,tb);
function loadOrders(){
 if(!user)return;
 api('api/my_orders.php').then(function(d){
  box.innerHTML='';var p=document.createElement('p');box.appendChild(p);
  if(!d.orders.length){p.textContent='No orders on this account yet.';return}
  p.textContent='Your recent orders';
  var c=document.createElement('div');c.className='chips';
  d.orders.forEach(function(o){
   var b=document.createElement('button');b.type='button';
   b.textContent=o.order_no+' · '+o.status+' · ₱'+Number(o.total).toLocaleString('en-PH');
   b.onclick=function(){$('#oid').value=o.order_no;$('#tform').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}))};
   c.appendChild(b);
  });
  box.appendChild(c);
 }).catch(function(){});
}

window.__authRefreshOrders=loadOrders;
function fill(set){
 [['#name','name'],['#phone','phone'],['#addr','address']].forEach(function(p){
  var el=$(p[0]);if(!el||!user)return;
  if(set&&!el.value)el.value=user[p[1]];
  if(!set&&el.value===user[p[1]])el.value='';
 });
}

function render(){
 setTimeout(function(){window.__authUser=user;document.dispatchEvent(new Event('authchange'))},0);
 menu.querySelectorAll('[data-auth]').forEach(function(a){a.remove()});
 clearInterval(poll);
 if(user){
  if(user.role==='admin'||user.role==='staff')link('Dashboard',user.role==='admin'?'admin.php':'staff.php');else link('My orders','#track');
  link('Log out','#',function(){api('api/auth.php?action=logout',{}).then(function(){landed(false);fill(false);user=null;render();toast('You are logged out.')})});
  fill(true);if(user.role==='customer'){box.hidden=false;loadOrders();poll=setInterval(loadOrders,15000)}else box.hidden=true;
 }else{
  link('Log in','#login',function(){open('login')});
  link('Register','#register',function(){open('register')});
  box.hidden=true;
 }
}
$('#form').addEventListener('submit',function(){if(user)setTimeout(loadOrders,1500)});

render();
api('api/auth.php?action=me').then(function(d){user=d.user;render();if(user&&user.role!=='customer'&&!landed()){goDash();return}if(!user&&new URLSearchParams(location.search).get('login'))open('login')}).catch(function(){});
})();
