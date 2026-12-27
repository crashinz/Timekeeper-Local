'use strict'
const assert=require('node:assert/strict')
const fs=require('node:fs')
const os=require('node:os')
const path=require('node:path')
const {execFileSync}=require('node:child_process')
const {createEngine,answer,phpRuntime}=require('./desktop')
const {bin,args,env}=phpRuntime()
for(const suite of ['commands-test.php','calendar-test.php'])
  execFileSync(bin,[...args,path.join(__dirname,suite)],{env,stdio:'inherit'})

async function test(){
  const root=fs.mkdtempSync(path.join(os.tmpdir(),'Timekeeper sample '))
  try{
    const folder=path.join(root,'engine')
    fs.mkdirSync(folder)
    // Copy source only, even when tests run inside a configured installation.
    for(const f of ['core.php','features.php','cron.php','commands.json','enhancements.php','keepsakes.php',
        'calendar.php','extras.php','desktop.php','storage.php','state.example.json','legacy.php','timekeeper.png'])
      fs.copyFileSync(path.join(__dirname,'engine',f),path.join(folder,f))
    fs.utimesSync(path.join(folder,'timekeeper.png'),new Date(0),new Date(0))
    const commands=[],messages=[],profiles=[],icons=[]
    let callback
    const rest={
      get(route){if(route.endsWith('/commands'))return commands
        if(route.endsWith('/emojis'))return {items:icons}
        return [{id:'post'}]},
      post(route,options){
        if(route.endsWith('/callback')){callback=options;return}
        const {body}=options
        if(route.endsWith('/commands')){commands.push(body);return body}
        if(route.endsWith('/emojis')){icons.push({id:String(icons.length+1),name:body.name});return icons.at(-1)}
        messages.push(body);return {id:'post'}
      },
      patch(route,{body}){if(route.endsWith('@me'))profiles.push(body);return {id:'post',pinned:true}},
      put(){},delete(){}
    }
    const cfg={server:'111111111111111111',channel:'222222222222222222',app:'333333333333333333'}
    const run=createEngine(cfg,rest,folder)
    const state=()=>JSON.parse(fs.readFileSync(path.join(folder,'state.json')))
    let id=0
    async function dispatch(name,options={},type=2,channel=cfg.channel){
      const data=[3,5].includes(type)?{custom_id:name,...options}:{name,options:Object.entries(options).map(([name,value])=>({name,value}))}
      callback=null
      await answer({id:String(++id),application_id:cfg.app,guild_id:cfg.server,channel_id:channel,type,data,
        message:{flags:64},token:'mock',member:{user:{id:'444444444444444444'},permissions:'32'}},run,rest,()=>{})
      assert.equal(callback.auth,false)
      return callback.body
    }
    await run('init')
    assert.deepEqual(Object.keys(state().timers),[])
    await run('register');await run('register')
    assert.equal(commands.length,45)
    assert.equal((await dispatch('streakhelp')).data.flags,64)
    assert.equal((await dispatch('streaks',{},2,'wrong')).data.flags,64)
    const sample={name:'Sample'}
    assert.equal((await dispatch('setstreak',{...sample,direction:'up',days:2})).data.flags,undefined)
    assert.equal((await dispatch('streakp',sample)).data.flags,64)
    assert.equal((await dispatch('streak',sample,4)).data.choices[0].name,'Sample')
    assert.equal((await dispatch('streakpreview',sample)).data.embeds.length,8)
    await dispatch('dashboard')
    await run('tick')
    assert.equal(messages[0].flags,4096)
    assert.equal((await dispatch('board:stats',{},3)).data.flags,64)
    const calendar=await dispatch('board:days',{},3)
    assert.equal(calendar.data.flags,64)
    assert.equal(callback.files[0].contentType,'image/png')
    assert.equal(callback.files[0].data.readUInt32BE(),0x89504e47)
    const quarter=calendar.data.components[0].components.find(b=>!b.disabled)
    assert.equal((await dispatch(quarter.custom_id,{},3)).type,7)
    assert.match(callback.files[0].name,/calendar-.*png/)
    await run('art')
    assert.equal(profiles.length,2)
    assert.ok(icons.some(x=>x.name.startsWith('medal_')))
    const stop=await dispatch('stopstreak',sample)
    assert.equal(stop.data.flags,64)
    const saved=await dispatch(stop.data.components[0].components[0].custom_id,{},3)
    assert.equal(saved.type,7)
    assert.equal(saved.data.flags,undefined)
    await run('init')
    assert.equal(state().timers.sample.history.length,1)
    await dispatch('exportstreaks',sample)
    assert.equal(callback.body.data.flags,64)
    assert.match(callback.files[0].data.toString(),/Sample/)
    await dispatch('setstreak',{name:'Break',direction:'down',hours:1,keyholder:'<@444444444444444444>'})
    const original=state().timers.break.target
    const modal=await dispatch('board:more',{},3)
    assert.equal(modal.type,9)
    const review=await dispatch(modal.data.custom_id,{components:[{component:{custom_id:'minutes',value:'5'}}]},5)
    assert.equal(review.data.flags,64)
    assert.equal(state().timers.break.target,original)
    await dispatch(review.data.components[0].components[0].custom_id,{},3)
    assert.equal(state().timers.break.target,original+300000)
    await assert.rejects(createEngine({...cfg,server:'different'},rest,folder)('init'),{code:1001})
    const prior=path.join(root,'timers.json')
    const old=JSON.stringify([['before',{name:'Before',target:Date.now()-1000,down:false}]])
    fs.writeFileSync(prior,old)
    fs.writeFileSync(path.join(root,'dashboard-'+cfg.channel+'.json'),JSON.stringify({enabled:true,id:'previous'}))
    fs.unlinkSync(path.join(folder,'state.json'))
    await run('init')
    assert.equal(state().board.id,'previous')
    assert.equal(state().timers.before.name,'Before')
    assert.equal(fs.readFileSync(prior,'utf8'),old)
    console.log('Desktop bridge, 45 commands, private replies, autocomplete, CSV, profile, icons and migration passed.')
  }finally{fs.rmSync(root,{recursive:true,force:true})}
}
test().catch(error=>{console.error(error);process.exitCode=1})
