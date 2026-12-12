const calendar=new Intl.DateTimeFormat('sv-SE',{timeZone:'America/New_York',year:'numeric',month:'2-digit',day:'2-digit'})
const easternDay=now=>calendar.format(now)

async function cleanup(channel,state,save) {
  if (!state.previous) return
  try { await channel.messages.delete(state.previous) }
  catch(err) { if(err.code!==10008) throw err }
  const {previous,...current}=state
  save(current)
}
const {MessageFlags,MessageType}=require('discord.js')
const clock=new Intl.DateTimeFormat('en-GB',{timeZone:'America/New_York',hour:'2-digit',minute:'2-digit',hourCycle:'h23'})
const silent=message=>({...message,flags:MessageFlags.SuppressNotifications})
async function bump(channel,state,message,save,log,pinned,now=Date.now()) {
  const day=easternDay(now)
  // A short grace period covers reconnects without late-night catch-up posts.
  if (state.day>=day || state.previous || !/^14:0[0-4]$/.test(clock.format(now))) return
  const fresh=await channel.guild.channels.fetch(channel.id,{force:true})
  const last=fresh?.lastMessageId
  if (!last) return
  let newest=last===state.id
  if (!newest) {
    const latest=await channel.messages.fetch({message:last,force:true,cache:false}).catch(()=>null)
    newest=latest?.type===MessageType.ChannelPinnedMessage && latest.reference?.messageId===state.id
  }
  if (newest) {
    if (!pinned) await channel.messages.pin(state.id)
    save({...state,day})
    log('Dashboard already newest. Pin checked.')
    return
  }
  const sent=await channel.send(silent(message))
  try {
    await channel.messages.pin(sent.id)
  } catch(err) {
    // Keep editing the original dashboard if the new pin fails.
    const rollback={...state,day,previous:sent.id}
    save(rollback)
    await cleanup(channel,rollback,save)
    throw err
  }
  const next={...state,day,id:sent.id,previous:state.id}
  save(next)
  await cleanup(channel,next,save)
  log('Dashboard silently reposted and pinned for '+day+' Eastern.')
}
module.exports={easternDay,bump,cleanup,silent}
