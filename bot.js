'use strict'
const {Client,Events,GatewayIntentBits,PermissionFlagsBits,ActivityType}=require('discord.js')
const fs=require('node:fs')
const net=require('node:net')
const path=require('node:path')
const {createEngine,answer,phpRuntime}=require('./desktop')
const commands=require('./engine/commands.json')
const known=new Set(commands.map(c=>c.name))
const {SERVER_ID,CHANNEL_ID,DISCORD_TOKEN}=process.env
delete process.env.DISCORD_TOKEN

function log(message){
  console.log(message)
  try{fs.appendFileSync(path.join(__dirname,'bot.log'),new Date().toISOString()+' '+message+'\n')}catch{}
}
function fail(reason){log(reason);process.exit(1)}
try{phpRuntime()}catch(error){fail(error.message)}
if(!/^\d{17,20}$/.test(SERVER_ID)||!/^\d{17,20}$/.test(CHANNEL_ID)||!DISCORD_TOKEN)fail('Run Setup.cmd to save your own settings.')

const client=new Client({intents:[GatewayIntentBits.Guilds],
  presence:{activities:[{type:ActivityType.Watching,name:'/streakhelp'}]}})
client.on(Events.Error,()=>log('Discord connection error.'))
client.once(Events.ClientReady,async()=>{
  try{
    const guild=await client.guilds.fetch(SERVER_ID)
    const channel=await guild.channels.fetch(CHANNEL_ID)
    if(!channel?.isTextBased()||!channel.viewable)fail('Check server, text channel and View Channel permission.')
    const perms=channel.permissionsFor(client.user)
    for(const name of ['SendMessages','EmbedLinks','ReadMessageHistory','PinMessages','AttachFiles']){
      if(!perms?.has(PermissionFlagsBits[name]))log('Missing permission: '+name)
    }
    const run=createEngine({server:SERVER_ID,channel:CHANNEL_ID,app:client.user.id},client.rest)
    await run('init')
    let expiry,working=false,registering=false,registered=false,artBusy=false
    function schedule(at){
      clearTimeout(expiry)
      if(at!=null && at-Date.now()<=61000)
        expiry=setTimeout(()=>refresh(true),Math.max(250,at-Date.now()))
    }
    async function refresh(alertsOnly=false){
      if(working||!client.isReady())return
      working=true
      try{
        const {next}=await run(alertsOnly?'alerts':'tick')
        schedule(next)
      }catch(e){log('Timer update failed. Check permissions and storage. Code '+(e.code??e.name))}
      finally{working=false}
    }
    async function maintain(){
      if(!client.isReady())return
      if(!registered&&!registering){
        registering=true
        try{
          await run('register')
          registered=true
          log('Ready with '+commands.length+' commands. PID '+process.pid)
        }catch(e){log('Command registration failed. Retrying next minute. Code '+(e.code??e.name))}
        finally{registering=false}
      }
      if(!artBusy){
        artBusy=true
        try{await run('art')}catch(e){log('Icon update failed. Using fallback graphics. Code '+(e.code??e.name))}
        finally{artBusy=false}
      }
    }
    client.on(Events.Raw,packet=>{
      if(packet.t!=='INTERACTION_CREATE')return
      const i=packet.d
      if([3,5].includes(i.type) ? !/^(yes|no|board):/.test(i.data.custom_id) :
        ![2,4].includes(i.type)||!known.has(i.data.name))return
      answer(i,run,client.rest,schedule).catch(e=>log('Interaction failed. Code '+(e.code??e.name)))
    })
    function minute(){void refresh();void maintain()}
    minute()
    setInterval(minute,60000)
  }catch(e){
    if(e.code===1001)fail('This folder belongs to another app, server or channel. Use a fresh installation folder.')
    fail('Startup failed. Check server access and local data files. Code '+(e.code??e.name))
  }
})
async function login(){
  for(;;){
    try{await client.login(DISCORD_TOKEN);return}
    catch(e){
      if(e.code==='TokenInvalid'||e.status===401)fail('Invalid token. Run Setup.cmd again.')
      log('Waiting for Discord. Retrying in 30 seconds.')
      await new Promise(resolve=>setTimeout(resolve,30000))
    }
  }
}
const lock=net.createServer(socket=>socket.end())
lock.on('error',e=>fail(e.code==='EADDRINUSE'?'A timer bot is already running for this server.':'Cannot lock this installation.'))
lock.listen('\\\\.\\pipe\\StreakBot-'+SERVER_ID,()=>void login())
