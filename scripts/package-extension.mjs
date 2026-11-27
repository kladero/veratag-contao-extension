import {readFileSync, writeFileSync, lstatSync, mkdirSync} from 'node:fs'
import {dirname, resolve} from 'node:path'
import {deflateRawSync} from 'node:zlib'

const stamp = 0x5021 // 2020-01-01 00:00:00 (DOS date; archive entries have no mutable file metadata).
function crc32(buf) {
  let crc = 0xffffffff
  for(const byte of buf) {
    crc ^= byte
    for(let bit=0;bit<8;bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xedb88320 : 0)
  }
  return (crc ^ 0xffffffff) >>> 0
}
function header(length) { return Buffer.alloc(length) }
function u16(data, at, value) { data.writeUInt16LE(value,at) }
function u32(data, at, value) { data.writeUInt32LE(value,at) }
const textTypes=/\.(?:php|json|html|twig|js|jsx|ts|tsx|css|md|txt|svg|yaml|yml|xml|neon|mjs)$/i
export function readVersion(root) {
  const manifest=JSON.parse(readFileSync(resolve(root,'package.json'),'utf8'))
  const lock=JSON.parse(readFileSync(resolve(root,'package-lock.json'),'utf8'))
  if(!/^[a-z][a-z0-9-]*$/.test(manifest.name) || !/^\d+\.\d+\.\d+$/.test(manifest.version) ||
     lock.version!==manifest.version || lock.name!==manifest.name)
    throw new Error('Package name or version differs from locked manifest')
  return {name:manifest.name,version:manifest.version}
}
/** Entries: { name: repository-relative POSIX path, path: absolute on disk }. */
export function zipEntries(entries, dest) {
  const unique=new Set(), local=[], central=[]
  let offset=0
  for(const e of [...entries].sort((a,b)=>a.name.localeCompare(b.name,'en'))) {
    const name=e.name
    if(name.startsWith('/') || name.includes('\\') || name.split('/').some(x=>x==='' || x==='..') || unique.has(name))
      throw new Error(`Unsafe or duplicate archive name: ${name}`)
    unique.add(name)
    if(lstatSync(e.path).isSymbolicLink())throw new Error(`Symlink forbidden: ${e.path}`)
    const filename=Buffer.from(name,'utf8')
    const raw=readFileSync(e.path)
    const bytes = textTypes.test(name) ? Buffer.from(raw.toString('utf8').replaceAll('\r\n','\n')) : raw
    const compressed=deflateRawSync(bytes,{level:9})
    const crc=crc32(bytes)
    const h=header(30)
    u32(h,0,0x04034b50);u16(h,4,20);u16(h,6,0x0800);u16(h,8,8);u16(h,10,0);u16(h,12,stamp)
    u32(h,14,crc);u32(h,18,compressed.length);u32(h,22,bytes.length);u16(h,26,filename.length)
    local.push(h,filename,compressed)
    const c=header(46)
    u32(c,0,0x02014b50);u16(c,4,20);u16(c,6,20);u16(c,8,0x0800);u16(c,10,8)
    u16(c,12,0);u16(c,14,stamp);u32(c,16,crc);u32(c,20,compressed.length)
    u32(c,24,bytes.length);u16(c,28,filename.length);u32(c,42,offset)
    central.push(c,filename)
    offset+=h.length+filename.length+compressed.length
  }
  const center=Buffer.concat(central)
  const end=header(22)
  u32(end,0,0x06054b50);u16(end,8,entries.length);u16(end,10,entries.length)
  u32(end,12,center.length);u32(end,16,offset)
  mkdirSync(dirname(dest),{recursive:true})
  writeFileSync(dest,Buffer.concat([...local,center,end]))
  console.log(`Deterministic ZIP: ${dest} (${entries.length} entries)`)
}
export function zipCentralEntries(path) {
  const source=readFileSync(path), entries=new Map()
  const footer=source.lastIndexOf(Buffer.from([0x50,0x4b,0x05,0x06]))
  if(footer<0)throw new Error(`Invalid ZIP central directory: ${path}`)
  let pos=source.readUInt32LE(footer+16)
  for(let i=0,n=source.readUInt16LE(footer+10);i<n;i++){
    if(source.readUInt32LE(pos)!==0x02014b50)throw new Error('Invalid ZIP entry header')
    const length=source.readUInt16LE(pos+28), extra=source.readUInt16LE(pos+30), comment=source.readUInt16LE(pos+32)
    const filename=source.subarray(pos+46,pos+46+length).toString('utf8')
    entries.set(filename,source.readUInt32LE(pos+16))
    pos+=46+length+extra+comment
  }
  return entries
}
