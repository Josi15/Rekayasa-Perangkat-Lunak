import { delay } from './api.js'
import * as d from '../data/student.js'
import { store } from './studentStore.js'
import { authService } from './authService.js'

const KEY = (uid) => `simba_profile_${uid}`
const emailRe = /^\S+@\S+\.\S+$/

export function validateProfile(v) {
  const e = {}
  if (v.name.trim().length < 3) e.name = 'Nama minimal 3 karakter.'
  if (!emailRe.test(v.email.trim())) e.email = 'Format email tidak valid.'
  if (v.phone && !/^[0-9+\-\s]{8,16}$/.test(v.phone.trim())) e.phone = 'Nomor telepon 8-16 karakter (angka, +, -).'
  if (v.address.length > 200) e.address = 'Alamat maksimal 200 karakter.'
  return e
}
export function validatePassword(v) {
  const e = {}
  if (!v.current) e.current = 'Kata sandi saat ini wajib diisi.'
  if (v.next.length < 8) e.next = 'Kata sandi baru minimal 8 karakter.'
  else if (!/[A-Za-z]/.test(v.next) || !/\d/.test(v.next)) e.next = 'Harus mengandung huruf dan angka.'
  else if (v.next === v.current) e.next = 'Kata sandi baru harus berbeda.'
  if (v.confirm !== v.next) e.confirm = 'Konfirmasi tidak sama.'
  return e
}

export const PHOTO_EXT = ['jpg', 'jpeg', 'png', 'webp']
export const PHOTO_MAX_MB = 2
export function validatePhoto(file) {
  const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : ''
  if (!PHOTO_EXT.includes(ext) || !file.type.startsWith('image/')) return `Tipe foto tidak didukung (hanya ${PHOTO_EXT.join(', ').toUpperCase()}).`
  if (file.size === 0) return 'Berkas foto kosong.'
  if (file.size > PHOTO_MAX_MB * 1048576) return `Ukuran foto melebihi batas ${PHOTO_MAX_MB} MB.`
  return null
}
// Memotong persegi & mengecilkan foto agar muat di localStorage (simulasi; diganti unggah ke backend).
export function readPhoto(file, size = 256) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      const side = Math.min(img.width, img.height)
      const canvas = document.createElement('canvas')
      canvas.width = canvas.height = size
      canvas.getContext('2d').drawImage(img, (img.width - side) / 2, (img.height - side) / 2, side, side, 0, 0, size, size)
      URL.revokeObjectURL(url)
      resolve(canvas.toDataURL('image/jpeg', 0.85))
    }
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Berkas bukan gambar yang valid.')) }
    img.src = url
  })
}

export const studentProfile = {
  async get(uid) {
    const session = authService.getSession()
    return delay({ ...d.profileSeed[uid], ...store.get(KEY(uid), {}), name: session.name, email: session.email })
  },
  async update(uid, v) {
    if (Object.keys(validateProfile(v)).length) throw new Error('Data profil tidak valid.')
    store.set(KEY(uid), { ...store.get(KEY(uid), {}), phone: v.phone.trim(), address: v.address.trim() })
    authService.updateSession({ name: v.name.trim(), email: v.email.trim().toLowerCase() })
    return this.get(uid)
  },
  async updatePhoto(uid, photo) {
    store.set(KEY(uid), { ...store.get(KEY(uid), {}), photo })
    return this.get(uid)
  },
  async removePhoto(uid) {
    const { photo: _removed, ...rest } = store.get(KEY(uid), {})
    store.set(KEY(uid), rest)
    return this.get(uid)
  },
  // Simulasi: tidak ada perubahan kata sandi yang tersimpan.
  async changePasswordSimulated(v) {
    if (Object.keys(validatePassword(v)).length) throw new Error('Data kata sandi tidak valid.')
    return delay({ simulated: true })
  },
}
