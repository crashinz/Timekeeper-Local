const {Client,Events,GatewayIntentBits,PermissionFlagsBits} = require('discord.js')
const fs = require('node:fs')
const net = require('node:net')
const path = require('node:path')
const {commands,timerStore,quiet} = require('./timers')
const {SERVER_ID,CHANNEL_ID,DISCORD_TOKEN} = process.env
const client = new Client({intents:[GatewayIntentBits.Guilds]})
const {bump,cleanup,silent}=require('./bump')
const known = new Set(commands.map(c=>c.name))
function log(message) {
  console.log(message)
  try { fs.appendFileSync(path.join(__dirname,'bot.log'), new Date().toISOString()+' '+message+'\n') } catch {}
}
function fail(reason) {
  log(reason)
  process.exit(1)
}
function render(message,permissions) {
  if(!message.embeds || permissions?.has(PermissionFlagsBits.EmbedLinks)) return message
  const card=message.embeds[0]
  return {content:('**'+card.title+'**\n'+card.description).slice(0,2000),embeds:[],allowedMentions:{parse:[]}}
}
function liveBoard(channel,store) {
  const file=path.join(__dirname,'dashboard-'+channel.id+'.json')
  let state=fs.existsSync(file)?JSON.parse(fs.readFileSync(file,'utf8')):{enabled:true}
  let busy=false, verified=false
  function save(next) {
    fs.writeFileSync(file+'.tmp',JSON.stringify(next))
    fs.renameSync(file+'.tmp',file)
    state=next
  }
  return async function refresh(action) {
    if(busy) return 'The dashboard is updating. Try again in a moment.'
    if(!state.enabled&&!action) return
    busy=true
    try {
      if(state.previous) {
        try { await cleanup(channel,state,save) }
        catch(e) {
          if(action==='off') throw e
          log('Previous dashboard cleanup will retry: '+e.code)
        }
      }
      if(action==='off') {
        if(state.id) await channel.messages.delete(state.id).catch(e=>{if(e.code!==10008)throw e})
        save({enabled:false})
        return 'Dashboard turned off. Timers are still running.'
      }
      const message=render(store.board(),channel.permissionsFor(client.user))
      let pinned=false
      if(state.id) {
        try {
          const edited=await channel.messages.edit(state.id,message)
          pinned=edited.pinned
          if(!verified && edited.id===state.id) { log('Dashboard edit verified.'); verified=true }
        }
        catch(e) {
          if(e.code!==10008) throw e
          save({enabled:false})
          if(!action) return
        }
      }
      if(state.id) await bump(channel,state,message,save,log,pinned)
      if(!state.id) {
        const sent=await channel.send(silent(message))
        save({enabled:true,id:sent.id})
        log('Live dashboard posted.')
      }
      return 'Dashboard updated · '+channel.url+'/'+state.id
    } finally {busy=false}
  }
}
async function run() {
  let dashboard
  const store = timerStore(path.join(__dirname,'timers.json'),SERVER_ID,CHANNEL_ID)
  client.on(Events.Error,()=>log('Discord connection error.'))
  client.on(Events.InteractionCreate,async i=>{
    if(i.isButton() && /^(yes|no):/.test(i.customId)) {
      try {
        const reply=render(store.button(i),i.appPermissions)
        delete reply.flags
        await i.update({content:null,components:[],...reply})
      } catch {log('Button failed. Check the timer before retrying.')}
      return
    }
    if ((!i.isAutocomplete() && !i.isChatInputCommand()) || !known.has(i.commandName)) return
    try {
      const response = store.handle(i)
      if (i.isAutocomplete()) await i.respond(response)
      else if (response.dashboard) {
        await i.deferReply({flags:64})
        await i.editReply(await dashboard(response.dashboard))
      } else await i.reply(render(response,i.appPermissions))
    } catch {
      log('Could not process '+i.commandName+'. Check storage and Discord connection.')
      if(i.deferred) await i.editReply('Could not update dashboard. Check Send Messages permission.').catch(()=>{})
      else if (!i.isAutocomplete() && !i.replied) await i.reply(quiet('Command failed. Check /streak before retrying.')).catch(()=>{})
    }
  })
  client.once(Events.ClientReady,async()=>{
    try {
      const guild = await client.guilds.fetch(SERVER_ID)
      const channel = await guild.channels.fetch(CHANNEL_ID)
      if (!channel?.isTextBased() || !channel.viewable) return fail('Check channel access.')
      if (!channel.permissionsFor(client.user)?.has(PermissionFlagsBits.SendMessages)) log('Missing Send Messages for countdown alerts.')
      log('Daily dashboard at 2 PM Eastern. Pin Messages: '+channel.permissionsFor(client.user)?.has(PermissionFlagsBits.PinMessages)+' / Read Message History: '+channel.permissionsFor(client.user)?.has(PermissionFlagsBits.ReadMessageHistory))
      dashboard=liveBoard(channel,store)
      const existing = await guild.commands.fetch()
      for (const command of commands) {
        const current = existing.find(c=>c.name===command.name && c.type===1)
        if (!current?.equals(command.toJSON())) await guild.commands.create(command)
      }
      const registered = await guild.commands.fetch()
      if (!commands.every(c=>registered.some(r=>r.name===c.name && r.type===1))) return fail('Incomplete command registration.')
      log('Ready in #'+channel.name+' with '+commands.length+' commands. PID '+process.pid)
      const minute=async()=>{
        try {store.daily()} catch {log('Backup failed. Check disk space.')}
        if(!client.isReady()) return
        try {await dashboard()} catch(e){log('Dashboard failed '+(e.code??e.name))}
      }
      await minute()
      setInterval(minute,60000)
      log('Automatic backups and dashboard scheduled. Embeds: '+channel.permissionsFor(client.user)?.has(PermissionFlagsBits.EmbedLinks))
      const avatar=path.join(__dirname,'avatar.png')
      const marker=path.join(__dirname,'avatar-applied.txt')
      if(fs.existsSync(avatar)&&!fs.existsSync(marker)) {
        client.user.setAvatar(avatar).then(user=>{
          fs.writeFileSync(marker,user.avatar)
          log('Avatar updated.')
        }).catch(e=>log('Avatar failed '+(e.code??e.name)))
      }
      let retry = 0
      setInterval(async()=>{
        if (!client.isReady() || Date.now()<retry) return
        try { await store.alerts(message=>channel.send(render(message,channel.permissionsFor(client.user)))) }
        catch {
          retry = Date.now()+60000
          log('Countdown alert failed. Check channel and file permissions. Retrying in one minute.')
        }
      },1000)
    } catch (err) { fail('Discord setup failed. Check server and channel permissions. Code '+(err.code??err.name)) }
  })
  for (;;) {
    try { await client.login(DISCORD_TOKEN); return }
    catch (err) {
      if (err.code==='TokenInvalid' || err.status===401) return fail('Invalid token. Run Setup.cmd again.')
      log('Waiting for Discord connection. Retrying in 30 seconds.')
      await new Promise(resolve=>setTimeout(resolve,30000))
    }
  }
}
if (!SERVER_ID || !CHANNEL_ID || !DISCORD_TOKEN) fail('Missing settings. Run Setup.cmd.')
// Windows releases this named pipe on exit, including after an unexpected shutdown.
const lock = net.createServer(socket=>socket.end())
lock.on('error',err=>fail(err.code==='EADDRINUSE'?'StreakBot is already running.':'Cannot open the StreakBot instance lock.'))
lock.listen('\\\\.\\pipe\\StreakBot-'+SERVER_ID,()=>run().catch(()=>fail('Cannot start. Check timers.json and folder access.')))







