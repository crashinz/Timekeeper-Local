const assert = require('node:assert/strict')
const fs = require('node:fs')
const {commands,timerStore} = require('./timers')
const path=require('node:path')
const dir=fs.mkdtempSync(path.join(require('node:os').tmpdir(),'StreakBot-test-'))
const file=path.join(dir,'timers.json')
const load = ()=>timerStore(file,'guild','room')
function check(commandName,seconds,fields={},extra={}) {
  const data = {name:'Test',direction:'up',...fields}
  const i = {guildId:'guild',channelId:'room',commandName,isAutocomplete:()=>false,
    options:{getString:k=>data[k],getInteger:k=>data[k],getFocused:()=>data.name},
    memberPermissions:{has:()=>true},...extra}
  const store=load()
  i.user={id:'owner'}
  let reply = store.handle(i,seconds*1000)
  if(reply.components) reply=store.button({...i,customId:reply.components[0].components[0].custom_id},seconds*1000)
  if(reply.embeds) reply.content=reply.embeds[0].description
  if (i.isAutocomplete()) return reply
  assert.ok(reply.content.length<=2000)
  return reply.content
}
async function test() {
  assert.equal(commands.length,16)
  const help = load().handle({commandName:'streakhelp',guildId:'guild',channelId:'room',isAutocomplete:()=>false})
  assert.equal(help.flags,require('discord.js').MessageFlags.Ephemeral)
  assert.ok(help.content.length<=2000)
  assert.equal(commands.find(c=>c.name==='streakhelp').options.length,0)
  for (const cmd of commands) assert.ok(help.content.includes('`/'+cmd.name+'` — '+cmd.description))
  console.log('Private help lists every registered command.')
  for(const cmd of commands) cmd.toJSON()
  fs.writeFileSync(file,JSON.stringify([['test',{name:'Test',down:false,target:0}]]))
  assert.match(check('streak',86401),/1d 0h 0m 1s/)
  assert.match(check('stopstreak',1,{},{memberPermissions:null}),/Manage Server/)
  assert.match(check('streaks',1,{},{channelId:'other'}),/designated/)
  assert.deepEqual(check('streak',1,{name:'es'},{isAutocomplete:()=>true}),[{name:'Test',value:'Test'}])
  assert.match(check('pausestreak',3),/paused/)
  assert.match(check('streak',30),/3s elapsed/)
  check('resumestreak',40)
  assert.match(check('stopstreak',50),/<t:50:f> — 0d 0h 0m 13s/)
  assert.match(check('stopstreak',52),/ended/)
  assert.match(check('streaks',53),/No running/)
  assert.match(check('setstreak',60,{name:' TEST ',days:2,hours:4,minutes:55}),/2d 4h 55m 0s elapsed.*\n.*\n.*13s/)
  assert.match(check('setstreak',65),/2d 4h 55m 5s/)
  check('pausestreak',68)
  check('deletestreak',90)
  assert.match(check('streakhistory',91),/<t:90:f> — 0d 0h 0m 3s/)
  assert.match(check('setstreak',92),/13s/)
  for(let n=1;n<=12;n++) check('setstreak',92+n)
  assert.match(check('streakhistory',105,{page:2}),/13s/)
  assert.match(check('setstreak',106,{direction:'down'}),/above zero/)
  check('setstreak',110,{direction:'down',seconds:10})
  check('pausestreak',112)
  const messages = []
  const send = async m=>messages.push(m.embeds[0].description)
  await load().alerts(send,200000)
  assert.equal(messages.length,0)
  assert.match(check('resumestreak',201),/8s remaining/)
  await load().alerts(send,208999)
  assert.equal(messages.length,0)
  await assert.rejects(load().alerts(async()=>{throw Error()},209000))
  const live = load()
  await Promise.all([live.alerts(send,215000),live.alerts(send,215000)])
  await load().alerts(send,220000)
  assert.equal(messages.length,1)
  assert.match(messages[0],/<t:209:f>/)
  for(let n=1;n<=30;n++) check('setstreak',230,{name:'Timer '+n})
  assert.equal(check('streak',230,{name:'Timer'},{isAutocomplete:()=>true}).length,25)
  assert.match(check('streaks',230,{page:3}),/Page 3\/3/)
  check('setstreak',1000,{name:'A'})
  check('editstreak',1001,{name:'A',minutes:3})
  assert.match(check('streak',1002,{name:'A'}),/3m 1s/)
  check('stopstreak',1003,{name:'A'})
  check('undostop',1004,{name:'A'})
  assert.match(check('streak',1005,{name:'A'}),/3m 4s/)
  check('stopstreak',1006,{name:'A'})
  check('renamestreak',1007,{name:'A',new_name:'B'})
  assert.match(check('streakrecord',1008,{name:'B'}),/3m 5s/)
  assert.match(check('streakstats',1008,{name:'B'}),/Average  0d 0h 3m 5s/)
  check('setstreak',1010,{name:'B'})
  const notices=[]
  const notify=async m=>notices.push(m.embeds[0].description)
  await load().alerts(notify,1200000)
  assert.equal(notices.filter(m=>m.includes('personal best')&&m.includes('B')).length,1)
  await load().alerts(notify,1200000)
  assert.equal(notices.filter(m=>m.includes('personal best')&&m.includes('B')).length,1)
  check('deletehistory',1201,{name:'B',run:1})
  assert.match(check('streakhistory',1202,{name:'B'}),/No completed/)
  const store=load()
  const i={user:{id:'a'},guildId:'guild',channelId:'room',commandName:'stopstreak',isAutocomplete:()=>false,memberPermissions:{has:()=>true},options:{getString:()=>'B'}}
  const confirm=store.handle(i,1203000).components[0].components[0].custom_id
  store.handle({...i,commandName:'pausestreak'},1204000)
  assert.match(store.button({...i,customId:confirm},1205000).content,/changed/)
  const buttons=store.handle(i,1206000).components[0].components
  assert.match(store.button({...i,customId:buttons[1].custom_id},1207000).content,/Canceled/)
  assert.ok(store.board().embeds[0].description.includes('paused'))
  store.daily()
  const backups=fs.readdirSync(path.join(dir,'backups'))
  assert.equal(backups.filter(f=>f.startsWith('daily')).length,1)
  assert.equal(backups.filter(f=>f.startsWith('change')).length,30)
  await store.alerts(notify,610000000)
  assert.ok(notices.some(m=>m.includes('7 day milestone')))
  console.log('All timer, permission, autocomplete, history, pagination and alert tests passed.')
}
test().finally(()=>{fs.rmSync(dir,{recursive:true,force:true})})





