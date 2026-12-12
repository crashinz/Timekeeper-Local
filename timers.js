const fs = require('node:fs')
const { MessageFlags, PermissionFlagsBits, SlashCommandBuilder } = require('discord.js')

const path = require('node:path')
const {randomUUID} = require('node:crypto')
const descriptions = {
  streakhelp:'Show this private command guide',
  dashboard:'Publish or refresh the live timer dashboard, or turn it off',
  streakstats:'See count-up attempts, total time, average and extremes',
  streakrecord:'Show the best completed count-up and compare your current run',
  editstreak:'Set the exact elapsed or remaining time without restarting',
  renamestreak:'Rename a timer and all its past runs',
  undostop:'Reverse the latest stop and continue from when it stopped',
  deletehistory:'Remove one numbered result from /streakhistory',
  streak: 'Check a streak or countdown',
  streaks: 'List running and paused timers',
  streakhistory: 'See the end dates and durations of previous count-ups',
  setstreak: 'Start a timer. Replacing a count-up saves its result.',
  stopstreak: 'End a count-up and save its result',
  pausestreak: 'Freeze a timer',
  resumestreak: 'Continue a paused timer',
  deletestreak: 'Remove a timer, saving any current count-up and keeping its history'
}
const publicCommands = new Set(['streakhelp','streak','streaks','streakhistory','streakstats','streakrecord'])
const commands = Object.entries(descriptions).map(([name, description]) => {
  const cmd = new SlashCommandBuilder().setName(name).setDescription(description)
  if (!publicCommands.has(name)) cmd.setDefaultMemberPermissions(PermissionFlagsBits.ManageGuild)
  if (name==='dashboard') cmd.addStringOption(o=>o.setName('action').setDescription('Default is show').addChoices({name:'Show or refresh',value:'show'},{name:'Turn off',value:'off'}))
  if (name==='renamestreak') cmd.addStringOption(o=>o.setName('new_name').setDescription('New name for this timer and history').setRequired(true).setMaxLength(60))
  if (name==='deletehistory') cmd.addIntegerOption(o=>o.setName('run').setDescription('Run number from /streakhistory').setMinValue(1).setRequired(true))
  if (!['streakhelp','streaks','dashboard'].includes(name)) cmd.addStringOption(o => o.setName('name').setDescription('Streak name')
    .setRequired(true).setMaxLength(60).setAutocomplete(true))
  if (name === 'setstreak') {
    cmd.addStringOption(o => o.setName('direction').setDescription('Count up or down').setRequired(true)
      .addChoices({name:'Count up',value:'up'},{name:'Count down',value:'down'}))
  }
  if (['setstreak','editstreak'].includes(name)) {
    for (const [unit,max] of Object.entries({days:36500,hours:23,minutes:59,seconds:59})) {
      cmd.addIntegerOption(o => o.setName(unit).setDescription('Starting '+unit+' (0 to '+max+')').setMinValue(0).setMaxValue(max))
    }
  }
  if (name === 'streaks' || name === 'streakhistory') {
    cmd.addIntegerOption(o => o.setName('page').setDescription('Page number').setMinValue(1))
  }
  return cmd
})

const normalize = s => s.replace(/[\x00-\x1f\x7f]/g,' ').trim().replace(/\s+/g,' ')
const title = t => String.fromCharCode(96)+t.name.replaceAll(String.fromCharCode(96),"'")+String.fromCharCode(96)
const value = (t, now) => Math.max(0, ((t.pausedAt ?? now)-t.target)*(t.down ? -1 : 1))
const active = (t, now) => !t.removed && t.ended == null && (!t.down || value(t,now)>0)
const date = ms => '<t:'+Math.floor(ms/1000)+':f>'
function duration(ms,down=false) {
  const s = down ? Math.ceil(ms/1000) : Math.floor(ms/1000)
  return Math.floor(s/86400)+'d '+Math.floor(s/3600)%24+'h '+Math.floor(s/60)%60+'m '+s%60+'s'
}
function status(t,now) {
  if (t.ended != null) return title(t)+' stopped '+result(t.history[0])
  const time = value(t,now)
  if (t.down && !time) return title(t)+' finished '+date(t.target)
  return title(t)+' — '+duration(time,t.down)+(t.down?' remaining':' elapsed')+(t.pausedAt!=null?' ⏸ paused':'')
}
function result(row) { return date(row.end)+' — '+duration(row.ms) }
function archive(t,now) {
  const history = t?.history ?? []
  if (!t || !active(t,now) || t.down) return history
  return [{end:now,ms:value(t,now)},...history]
}
function pageOf(items, page, size, heading, format) {
  const pages = Math.ceil(items.length/size)
  if (page>pages) return 'Choose a page from 1 to '+pages+'.'
  const start = (page-1)*size
  return '**'+heading+'** · Page '+page+'/'+pages+'\n'+items.slice(start,start+size).map(format).join('\n')
}
const quiet = content => ({content,flags:MessageFlags.Ephemeral})
const show = (description,color=0x26cbb6,heading='StreakBot') => ({
  embeds:[{title:heading,description,color}],allowedMentions:{parse:[]}
})
const milestones = [7,30,60,100,180,365,500,730,1000]
const DAY = 86400000
const best = t => (t.history||[]).reduce((a,b)=>!a||b.ms>a.ms?b:a,null)
function baseline(t,now) {
  const ms = value(t,now)
  return {...t,day:Math.floor(ms/DAY),beat:!!best(t) && ms>=best(t).ms+1000}
}
function summary(t,now,cmd) {
  const rows=t.history||[], record=best(t)
  const running=active(t,now)&&!t.down
  const elapsed=running?value(t,now):0
  const stats=cmd==='streakstats'
  const lines=[title(t)]
  if (!t.removed && (cmd==='streak'||running)) {
    lines.push('⏱️  '+status(t,now).slice(title(t).length+1))
    if (active(t,now)) {
      if (!t.down) lines.push('Started  '+date(t.started??t.target))
      else if (t.pausedAt==null) lines.push('Finishes  '+date(t.target))
    }
  }
  if(record) {
    lines.push('🏆  **Longest completed run**\n'+duration(record.ms)+' · ended '+date(record.end))
    if(running) lines.push(elapsed>=record.ms+1000?'🔥  New personal best in progress!':'To beat the record  '+duration(record.ms+1000-elapsed,true))
  } else if(!t.down||cmd!=='streak') lines.push('No completed count-ups yet.')
  if(stats) {
    const total=rows.reduce((n,r)=>n+r.ms,0)
    lines.push('Attempts  **'+(rows.length+Number(running))+'** · Completed  **'+rows.length+'**')
    if(rows.length) lines.push('Shortest  '+duration(rows.reduce((a,b)=>Math.min(a,b.ms),Infinity))+'\nAverage  '+duration(total/rows.length)+'\nTotal completed time  '+duration(total))
  } else if(rows.length) lines.push('Completed runs  **'+rows.length+'**')
  return show(lines.join('\n\n'),t.pausedAt!=null?0xf6ae46:cmd==='streakrecord'?0xffbd41:t.down?0x7583fa:0x26cbb6,
    stats?'📊  Streak statistics':cmd==='streakrecord'?'🏆  Personal record':'⏱️  Timer')
}
function backup(file,daily=false,now=Date.now()) {
  if (!fs.existsSync(file)) return
  const folder=path.join(path.dirname(file),'backups')
  fs.mkdirSync(folder,{recursive:true})
  const prefix=daily?'daily-':'change-'
  const stamp=new Date(now).toISOString().replaceAll(':','-')
  const target=path.join(folder,prefix+(daily?stamp.slice(0,10):stamp+'-'+randomUUID())+'.json')
  if (daily && fs.existsSync(target)) return
  fs.copyFileSync(file,target)
  const files=fs.readdirSync(folder).filter(f=>f.startsWith(prefix)&&/^\w+-[0-9a-fT.Z-]+\.json$/.test(f)).sort().reverse()
  for (const f of files.slice(daily?14:30)) fs.unlinkSync(path.join(folder,f))
}

function timerStore(file, server, channel) {
  let timers = new Map(fs.existsSync(file) ? JSON.parse(fs.readFileSync(file,'utf8')) : [])
  const pending=new Map()
  function save(key,t,oldKey) {
    backup(file)
    const next = new Map(timers)
    if (oldKey) next.delete(oldKey)
    if (t) next.set(key,t)
    else next.delete(key)
    fs.writeFileSync(file+'.tmp', JSON.stringify([...next],null,2), {flush:true})
    fs.renameSync(file+'.tmp',file)
    timers = next
  }
  function handle(i,now=Date.now(),confirmed=false) {
    const cmd = i.commandName
    const auto = i.isAutocomplete()
    if (i.guildId!==server || i.channelId!==channel)
      return auto ? [] : quiet('Use this command in the designated channel.')
    if (!publicCommands.has(cmd) && !i.memberPermissions?.has(PermissionFlagsBits.ManageGuild))
      return auto ? [] : quiet('You need Manage Server to change a timer.')
    if (cmd==='streakhelp') {
      const group = isPublic => commands
        .filter(c => publicCommands.has(c.name) === isPublic)
        .map(c => '`/'+c.name+'` — '+c.description).join('\n')
      return quiet('## ⏱️ StreakBot commands\n**Everyone**\n'+group(true)+
        '\n\n**Requires Manage Server**\n'+group(false))
    }
    const list = [...timers.values()].sort((a,b)=>a.name.localeCompare(b.name))
    if (auto) {
      const query = normalize(i.options.getFocused()).toLowerCase()
      return list.filter(t => {
        if (!t.name.toLowerCase().includes(query)) return false
        switch(cmd) {
          case 'setstreak': case 'streakstats': case 'streakrecord': case 'renamestreak': return true
          case 'undostop': return t.ended!=null
          case 'editstreak': return active(t,now)
          case 'deletehistory':
          case 'streakhistory': return !!t.history?.length
          case 'stopstreak': return active(t,now) && !t.down
          case 'pausestreak': return active(t,now) && t.pausedAt == null
          case 'resumestreak': return active(t,now) && t.pausedAt != null
          default: return !t.removed
        }
      }).slice(0,25).map(({name})=>({name,value:name}))
    }
    const number = unit => i.options.getInteger(unit) ?? 0
    if (cmd==='streaks') {
      const running = list.filter(t=>active(t,now))
      return show(running.length ? pageOf(running,number('page')||1,10,'Active timers',t=>status(t,now)) : 'No running or paused timers.')
    }
    if(cmd==='dashboard') return {dashboard:i.options.getString('action')||'show'}
    const name = normalize(i.options.getString('name'))
    if (!name) return quiet('Enter a name for this timer.')
    const key = name.toLowerCase()
    const t = timers.get(key)
    const ask = text=>{
      for(const [id,p] of pending) if(p.until<now) pending.delete(id)
      const id=randomUUID()
      pending.set(id,{i,key,t,until:now+60000})
      return {...quiet(text+'\nConfirm within 60 seconds.'),allowedMentions:{parse:[]},components:[{type:1,components:[
        {type:2,style:4,label:'Confirm',custom_id:'yes:'+id},{type:2,style:2,label:'Cancel',custom_id:'no:'+id}]}]}
    }
    if (cmd==='streakstats'||cmd==='streakrecord') return t?summary(t,now,cmd):quiet('Unknown name.')
    if (cmd==='renamestreak') {
      if (!t) return quiet('Unknown name.')
      const newName=normalize(i.options.getString('new_name')), newKey=newName.toLowerCase()
      if (!newKey || (newKey!==key && timers.has(newKey))) return quiet('Choose a nonempty, unused name.')
      const next={...t,name:newName}
      save(newKey,next,key)
      return show('Renamed '+title(t)+' to '+title(next)+' including all history.')
    }
    if (cmd==='deletehistory') {
      const index=number('run')-1, row=t?.history?.[index]
      if (!row) return quiet('Check the current run numbers in /streakhistory.')
      if (!confirmed) return ask('Delete run #'+(index+1)+' from '+title(t)+'? '+result(row))
      const history=t.history.filter((_,j)=>j!==index)
      let next={...t,history}
      if (index===0 && t.ended!=null) next={name:t.name,history,removed:true}
      if (active(next,now)&&!next.down) next=baseline(next,now)
      save(key,next.removed&&!history.length?null:next)
      return show('Removed the selected result for '+title(t)+'.')
    }
    if (cmd==='streakhistory') {
      if (!t?.history?.length) return quiet('No completed count-ups for that name yet.')
      return show(pageOf(t.history,number('page')||1,10,title(t)+' · Ended runs, newest first',row=>'#'+(t.history.indexOf(row)+1)+'  '+result(row)))
    }
    if (cmd==='editstreak'||cmd==='setstreak') {
      const start = 1000*(number('days')*86400+number('hours')*3600+number('minutes')*60+number('seconds'))
      const editing=cmd==='editstreak'
      if (editing && (!t||!active(t,now))) return quiet('Only running and paused timers can be edited.')
      if (editing && ['days','hours','minutes','seconds'].every(k=>i.options.getInteger(k)==null)) return quiet('Enter the new total. Omitted units count as zero.')
      const down = editing?t.down:i.options.getString('direction')==='down'
      if (down && !start) return quiet('Set a countdown above zero.')
      if (editing) {
        if(!confirmed) return ask('Set '+title(t)+' to '+duration(start)+(down?' remaining':' elapsed')+'? History stays unchanged.')
        const next=baseline({...t,started:t.started??t.target,target:(t.pausedAt??now)+(down?start:-start)},now)
        save(key,next)
        return show('Updated '+status(next,now))
      }
      if (t && active(t,now) && !confirmed) return ask('Replace '+status(t,now)+' with '+duration(start)+(down?' counting down':' counting up')+'? '+(t.down?'The previous countdown will be canceled.':'The existing run will be saved.'))
      const history = archive(t,now)
      const next = baseline({name,down,target:now+(down?start:-start),started:now-start,history},now)
      save(key,next)
      let message = 'Started '+status(next,now)
      if (history.length) message += '\n**Previous count-ups ended**\n'+history.slice(0,10).map(result).join('\n')
      if (history.length>10) message += '\nSee all '+history.length+' runs with /streakhistory.'
      return show(message)
    }
    if (!t || t.removed) return quiet('No timer by that name. Try /streaks or /streakhistory.')
    if (cmd==='streak') return summary(t,now,cmd)
    if (cmd==='undostop') {
      if(t.ended==null) return quiet('Only a stopped count-up can be restored before a new run starts.')
      if(!confirmed) return ask('Undo the last stop for '+title(t)+'? The stopped time will count unless paused.')
      const [row,...history]=t.history
      const next={...t.previous,name:t.name,down:false,history}
      if (!t.previous) next.target=t.ended-row.ms
      save(key,next)
      return show('Restored '+status(next,now))
    }
    if (cmd==='deletestreak') {
      if(!confirmed) return ask('Remove '+title(t)+'? Saved runs stay available. Any running count-up will be recorded.')
      const history = archive(t,now)
      save(key,history.length ? {name:t.name,history,removed:true} : null)
      return show('Removed '+title(t)+(history.length ? '. Saved runs are still in /streakhistory.' : '.'))
    }
    if (!active(t,now)) return quiet('That timer has ended. Use /setstreak to start again.')
    if (cmd==='stopstreak') {
      if (t.down) return quiet('Only count-ups can be stopped. Use /deletestreak to cancel a countdown.')
      if(!confirmed) return ask('Stop and save '+status(t,now)+'?')
      const {history,...previous}=t
      const ended = {name:t.name,down:false,ended:now,history:archive(t,now),previous}
      save(key,ended)
      return show(status(ended,now)+'\nSaved to /streakhistory.')
    }
    let next
    if (cmd==='pausestreak') {
      if (t.pausedAt!=null) return quiet('Already paused.')
      next = {...t,pausedAt:now}
    } else if (cmd==='resumestreak') {
      if (t.pausedAt==null) return quiet('That timer is not paused.')
      next = {...t,started:t.started??t.target,target:t.target+now-t.pausedAt}
      delete next.pausedAt
    } else return quiet('Unknown command.')
    save(key,next)
    return show((cmd==='resumestreak'?'Resumed ':'')+status(next,now))
  }

  // Serial delivery prevents overlapping ticks. Never overwrite a newer timer after an async send.
  let sending = false
  async function alerts(send,now=Date.now()) {
    if (sending) return
    sending = true
    try {
      for (const [key,t] of timers) {
        if(!t.down && active(t,now) && t.pausedAt==null && timers.get(key)===t) {
          const current=baseline(t,now)
          if(t.day==null) {save(key,current); continue}
          const crossed=milestones.filter(d=>t.day<d && current.day>=d)
          const events=[]
          if(crossed.length) events.push('🎉  '+crossed.join(', ')+' day milestone reached!')
          if(!t.beat && current.beat) events.push('🏆  New personal best! Previous record was '+duration(best(t).ms)+'.')
          if(events.length) {
            await send(show(status(t,now)+'\n\n'+events.join('\n'),0xffac38,'🔥  Streak achievement'))
            if(timers.get(key)===t) save(key,current)
          }
          continue
        }
        if (!t.down || t.notified || t.pausedAt!=null || now<t.target || timers.get(key)!==t) continue
        await send(show('⏰ Countdown complete! '+status(t,now)))
        if (timers.get(key)===t) save(key,{...t,notified:true})
      }
    } finally { sending = false }
  }
  function button(i,now=Date.now()) {
    const [action,id]=i.customId.split(':')
    const p=pending.get(id)
    if(!p||p.i.user.id!==i.user.id||i.guildId!==server||i.channelId!==channel) return quiet('Expired or unavailable. Run the command again.')
    pending.delete(id)
    if(action!=='yes') return quiet('Canceled. Nothing changed.')
    if(!i.memberPermissions?.has(PermissionFlagsBits.ManageGuild)||p.until<now||timers.get(p.key)!==p.t)
      return quiet('Expired or changed. Check the timer and try again.')
    return handle(p.i,now,true)
  }
  function board(now=Date.now()) {
    const items=[...timers.values()].filter(t=>active(t,now)).sort((a,b)=>a.name.localeCompare(b.name))
    const lines=items.slice(0,12).map(t=>(t.pausedAt!=null?'⏸️':t.down?'⏳':'🟢')+'  '+status(t,now))
    if(items.length>12) lines.push('Plus '+(items.length-12)+' more · /streaks')
    if(!items.length) lines.push('No active timers yet.')
    return show(lines.join('\n\n')+'\n\nUpdated <t:'+Math.floor(now/1000)+':R> · Every minute · /streak for details',0x29d3cb,'🔥  Live timers')
  }
  return {handle,alerts,button,board,daily:()=>backup(file,true)}
}
module.exports = {timerStore,commands,quiet}





