// Checks the Control Room page with a stand-in database. Usage: node tools/control_room/test.js [folder for screenshots]
const {chromium}=require('playwright'),fs=require('fs'),path=require('path');const out=process.argv[2]||'.';
const mock=()=>{const now=Math.floor(Date.now()/1000);
 const S={agents:{dispatcher:{state:'ready',t:now},forecast:{state:'working',t:now},alerts:{state:'idle',t:now},channel:{state:'idle',t:now},ads:{state:'idle',t:now}},
 jobs:{a1:{title:'Evening Forecast draft',request:'Write tonight’s Evening Forecast from my video, with highs maps',agent:'forecast',why:'This is a blog post',state:'working',now:'Building the highs maps',start:now-260,t:now-30,where:'Website',steps:[{name:'Write-up',state:'done'},{name:'Highs maps',state:'working',where:'Website'},{name:'Title image',state:'next'}]},
  b1:{title:'Wreckhouse graphic',request:'Make the Wreckhouse gauge graphic',agent:'alerts',why:'This is a warning graphic',state:'needs',t:now-60,card:'c1',where:'Facebook'},
  b2:{title:'Long job name that keeps going so we can see how a title wraps on a small phone screen',agent:'channel',state:'working',start:now-4000,t:now-3000,where:'24-hour TV'},
  d1:{title:'Which map?',agent:'',state:'question',question:'Newfoundland, Labrador, or both?',t:now-10},
  e1:{title:'Cover image',agent:'forecast',state:'done',end:now-9000,t:now-9000,result:'Made and placed in the draft.'}},
 triggers:{t1:{agent:'alerts',title:'Post when gusts pass 100',state:'waiting',cond:'Gust over 100 km/h',now:'now 90 at 7:31 AM',words:'post the facebook link when winds go over 100',action:'Posts the Wreckhouse graphic to Facebook',where:'Facebook',expires:now+30000,t:now}},
 feed:{s1:{title:'New one',status:'scheduled',t:now-400,at:now+3600,post_id:'f2',where:'Facebook',fb:{caption:'Lightning <b>post</b>'}},s2:{title:'Rain',status:'scheduled',t:now-401,at:now+7200,post_id:'f1',fb:{caption:'Rain post'}},s3:{title:'Pulled',status:'info',t:now-402,at:now+9999,post_id:'f3'},p1:{title:'Lightning map',status:'info',t:now-99,img:'/_blob/aa',full:'/_blob/bb'},p2:{title:'Alert maps',status:'done',t:now-200,fb:{caption:'x',imgs:['/_blob/cc','/_blob/dd']}},c1:{title:'Wreckhouse graphic',status:'pending',t:now-60,text:'Gust number is live.',fb:{caption:'💨 Wreckhouse update <b>x</b>',comment:'All alerts: https://sheerrweather.ca/alerts/'}}},
 snap:{current:{data:{built:now,scheduled:{ok:true,missing:['YouTube'],list:[{id:'f1',where:'Facebook',at:now+7200,text:'Rain post\nmore'},{id:'old',where:'X',at:now-50,text:'Gone out'},{id:'f3',where:'Facebook',at:now+9999,text:'Pulled post'}]},tasks:{ok:true,list:[{name:'TV 24-hour charts',agent:'channel',next:new Date(Date.now()+36e5).toISOString(),last:'ok'},{name:'Daily ad sheet check',agent:'ads',next:new Date(Date.now()+72e5).toISOString(),last:'ok'}]}}}}};
 const subs=[];const ds=(c,id)=>({id,exists:!!S[c][id],data:()=>S[c][id],metadata:{}});const fire=()=>subs.forEach(f=>f());window.S=S;window.fire=fire;window.sentMsgs=[];
 const col=c=>{const q={orderBy:()=>q,limit:()=>q,onSnapshot(f){const g=()=>f({docs:Object.keys(S[c]||{}).sort((a,b)=>(S[c][b].t||0)-(S[c][a].t||0)).map(i=>ds(c,i))});subs.push(g);setTimeout(g,20);}};return q;};
 const db={collection:col,doc:p=>{const [c,i]=p.split('/');return{onSnapshot(f){const g=()=>f(ds(c,i));subs.push(g);setTimeout(g,20);},async set(d){S[c][i]=d;fire();},async update(d){S[c][i]={...S[c][i],...d};fire();},async delete(){delete S[c][i];fire();}};}};
 const comments={anchorFor:async()=>({}),canSendToClaude:async()=>window.NOSEND?'no_session':'available',sendToClaude:async m=>{if(window.FAIL)throw{code:'claude_unavailable'};window.sentMsgs.push(m.text);}};
 window.claude={use:async n=>({db,comments,downloads:{save:async o=>{window.savedFile=o.filename;}},sample:async()=>({text:'Can’t do that here.'})}[n]||null)};};
(async()=>{const b=await chromium.launch();let bad=0;const ok=(n,c)=>{console.log(c?'ok  ':'FAIL',n);if(!c)bad++;};
 for(const [n,vp,dark] of [['desktop',{width:1360,height:1000}],['phone',{width:390,height:844}],['dark',{width:1360,height:1000},1]]){
  const p=await b.newPage({viewport:vp,colorScheme:dark?'dark':'light'});const errs=[];p.on('pageerror',e=>errs.push(e.message));await p.addInitScript(mock);
  await p.goto('file://'+path.resolve(__dirname,'index.html'));await p.waitForTimeout(500);await p.screenshot({path:`${out}/cr_${n}.png`,fullPage:true});
  ok(n+' no script errors '+errs.join(),!errs.length);ok(n+' nothing wider than the screen',await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  if(n!=='desktop'){await p.close();continue;}
  const bd=()=>p.locator('#board').innerText();
  ok('board counts',await p.evaluate(()=>[...document.querySelectorAll('.ct b')].map(x=>x.textContent).join()==='2,1,1,1'));
  ok('board: question can be answered',await p.locator('#sNeed >> text=Send answer').count()===1);ok('board: stuck job is a problem',/May be stuck[\s\S]*Long job name/i.test(await p.locator('#sProb').innerText()));
  ok('board: progress shown',/1 of 3 steps done/.test(await p.locator('#sWork').innerText()));ok('board: caption is text, not markup',(await bd()).includes('<b>x</b>'));
  await p.locator('#sWork summary').first().click();await p.evaluate(()=>fire());await p.waitForTimeout(80);ok('board: details stay open on a live update',await p.locator('#sWork >> text=Stop this job').isVisible());
  await p.locator('#sNeed >> text=Change it').click();await p.locator('#sNeed .chbox textarea').fill('bigger');await p.evaluate(()=>fire());await p.waitForTimeout(80);ok('board: typed change survives',await p.locator('#sNeed .chbox textarea').inputValue()==='bigger'&&await p.evaluate(()=>document.activeElement.dataset.draft==='c1'));await p.locator('#sNeed .chbox >> text=Cancel').click();
  ok('board: pictures shown',await p.locator('#sPics .pic').count()===3);await p.evaluate(()=>{window.fetch=async u=>{window.got=u;return{ok:true,blob:async()=>new Blob(['x'],{type:'image/jpeg'})};}});
  await p.locator('#sPics .pic').first().click();ok('picture opens full size',await p.evaluate(()=>document.querySelector('dialog.vw').open&&document.querySelector('dialog.vw img').getAttribute('src')==='/_blob/bb'));
  await p.click('dialog.vw >> text=Save picture');await p.waitForTimeout(80);ok('picture saves',await p.evaluate(()=>got==='/_blob/bb'&&savedFile==='lightning-map.jpg'));
  await p.click('dialog.vw >> text=Next');ok('next picture',await p.evaluate(()=>document.querySelector('dialog.vw img').getAttribute('src')==='/_blob/cc'));await p.click('dialog.vw >> text=Close');ok('picture closes',await p.evaluate(()=>!document.querySelector('dialog.vw').open));
  await p.click('[data-key="g:ads"]');ok('board: agent tile picks the target',/Ads/.test(await p.locator('#toName').innerText()));await p.click('#toClear');
  await p.click('.tab[data-pane=tr]');
  const t=()=>p.locator('#tree').innerText();
  ok('stuck job shows no word',/No word since/.test(await t()));ok('needs count',/2 things need you/.test(await p.locator('#needs').innerText()));
  ok('caption shown as text, not markup',(await t()).includes('<b>x</b>'));
  await p.fill('#q','make a snow map for Labrador');await p.press('#q','Enter');await p.waitForTimeout(150);
  ok('job sent, no agent picked',await p.evaluate(()=>/^JOB j\w+: make a snow map/.test(sentMsgs.at(-1))));ok('job shows on the board',/Just sent[\s\S]*choosing an agent/i.test(await p.locator('#sWork').innerText()));await p.click('.tab[data-pane=tr]');
  await p.fill('#q','post a map');await p.click('#ask');await p.waitForTimeout(100);await p.click('#log >> text=Send this to an agent');await p.waitForTimeout(150);ok('a question can become a job',await p.evaluate(()=>/^JOB j\w+: post a map/.test(sentMsgs.at(-1))));await p.click('.tab[data-pane=tr]');
  await p.click('[data-key="a:ads"]');ok('target picked',/Ads/.test(await p.locator('#toName').innerText()));
  await p.fill('#q','who is on slot 2');await p.click('#send');await p.waitForTimeout(150);ok('job addressed to ads',await p.evaluate(()=>/^JOB j\w+ for ads: /.test(sentMsgs.at(-1))));await p.click('.tab[data-pane=tr]');
  await p.click('#tree .fc.pending >> text=Change it');await p.locator('.chbox textarea').first().fill('shorter');await p.evaluate(()=>fire());await p.waitForTimeout(50);
  ok('typed change survives a live update',await p.locator('#tree .chbox textarea').inputValue()==='shorter');await p.locator('#tree .chbox >> text=Cancel').click();
  await p.click('#tree .fc.pending >> text=Approve');await p.waitForTimeout(100);ok('approve sent once',await p.evaluate(()=>sentMsgs.filter(x=>/^APPROVE card c1/.test(x)).length===1));ok('approved card leaves the Status board',await p.evaluate(()=>S.feed.c1.status==='approved'&&!document.querySelector('#sNeed').textContent.includes('Wreckhouse graphic')&&/You approved it/.test(document.querySelector('#sWork').textContent)));ok('approved card is in Activity',await p.evaluate(()=>/you approved this/.test(document.querySelector('#feed').textContent)));ok('no second approve button',await p.locator('#tree .fc.pending >> text=Approve').count()===0);
  await p.click('[data-key="j:a1"]');await p.locator('#job-a1 >> text=Stop this job').click();await p.waitForTimeout(80);ok('stop flag set',await p.evaluate(()=>S.jobs.a1.stop===true&&/^STOP job a1/.test(sentMsgs.at(-1))));
  await p.locator('#job-a1 select').selectOption('alerts');await p.waitForTimeout(50);ok('move sent',await p.evaluate(()=>/^MOVE job a1 to alerts/.test(sentMsgs.at(-1))));
  await p.click('[data-key="t:t1"]');await p.locator('#trig-t1 >> text=Cancel this').click();await p.waitForTimeout(80);ok('trigger cancelled',await p.evaluate(()=>S.triggers.t1.state==='cancelled'));
  await p.evaluate(()=>{FAIL=1});await p.fill('#q','keep me');await p.click('#send');await p.waitForTimeout(100);ok('failed send keeps text and removes the job',await p.inputValue('#q')==='keep me'&&await p.evaluate(()=>!Object.values(S.jobs).some(j=>j.request==='keep me')));
  await p.click('.tab[data-pane=ps]');const sc=await p.locator('#sch li').allInnerTexts();ok('scheduled list: next first, no repeats, none already out or pulled',sc.length===2&&/Lightning <b>post<\/b>/.test(sc[0])&&/Rain post/.test(sc[1]));ok('scheduled list says what it could not check',/Couldn't check: YouTube/.test(await p.locator('#schN').innerText()));
  for(const k of ['over','al','sr','ps','ads','tvj','tr','act']){await p.click(`.tab[data-pane=${k}]`);if(await p.locator('#p-'+k).isHidden())ok('tab '+k,false);}ok('old tabs open',!errs.length);
  await p.close();}
 await b.close();process.exit(bad?1:0);})();
