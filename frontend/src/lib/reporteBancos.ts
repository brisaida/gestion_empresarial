import type { Moneda, ReporteBancoCuenta, ReporteBancos } from '@/types'
import { coloresDocumento, type PrintEmpresa } from './printVenta'

/*
 * Reporte de bancos de un período, con la estructura de la hoja de bancos que llevan las empresas:
 * una sección por cuenta (remanente, movimientos, saldo en bancos y su reparto en disponible y
 * apartados) y al final la distribución del disponible en bancos. Se imprime (PDF) o se exporta a Excel.
 */

export const ORIGEN_BANCO: Record<string, string> = {
  venta: 'Venta', abono: 'Abono de cliente', compra: 'Compra', pago_proveedor: 'Pago a proveedor', pago_tarjeta: 'Pago de tarjeta',
  devolucion_venta: 'Devolución a cliente', devolucion_compra: 'Reembolso de proveedor', comision_pos: 'Comisión POS',
  deposito_caja: 'Depósito de caja', transferencia: 'Transferencia', gasto: 'Gasto', manual: 'Manual',
}

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']

const partes = (f: string) => { const [y, m, d] = f.slice(0, 10).split('-').map(Number); return { y, m, d } }

/** 2026-11-30 → "30 de noviembre de 2026" */
export const fechaLarga = (f: string) => { const { y, m, d } = partes(f); return `${d} de ${MESES[m - 1]} de ${y}` }

/** 2026-12-01 → 01/12/2026 */
export const fechaCorta = (f: string) => { const { y, m, d } = partes(f); return `${String(d).padStart(2, '0')}/${String(m).padStart(2, '0')}/${y}` }

/** "01-31 de diciembre 2026" si es un mismo mes; si no, "01/11/2026 al 15/12/2026". */
export function periodoTexto(desde: string, hasta: string) {
  const a = partes(desde), b = partes(hasta)
  if (a.y === b.y && a.m === b.m) return `${String(a.d).padStart(2, '0')}-${String(b.d).padStart(2, '0')} de ${MESES[a.m - 1]} ${a.y}`
  return `${fechaCorta(desde)} al ${fechaCorta(hasta)}`
}

/** Fecha del remanente: el día anterior al inicio del período. */
export function diaAnterior(f: string) {
  const { y, m, d } = partes(f)
  const x = new Date(Date.UTC(y, m - 1, d - 1))
  return x.toISOString().slice(0, 10)
}

export const detalleMovimiento = (m: { categoria: string | null; origen: string }) => m.categoria ?? ORIGEN_BANCO[m.origen] ?? m.origen

export const tituloCuenta = (c: ReporteBancoCuenta) =>
  `${c.banco} · ${c.nombre} · No. de cuenta ${c.numero || `•••• ${c.ultimos4}`}`

const simbolo = (m: Moneda) => (m === 'USD' ? '$' : 'L')
const num = (n: number) => Number(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',')
const din = (n: number, m: Moneda) => `${n < 0 ? '−' : ''}${simbolo(m)} ${num(Math.abs(n))}`
const esc = (s?: string | null) =>
  (s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]!))

/** Qué se incluye: un banco (su hoja), el consolidado (resumen + distribución) o todo. */
export type VistaReporte = 'todo' | 'consolidado' | number

export interface PartesReporte {
  cuentas: ReporteBancoCuenta[]   // hojas por banco a mostrar
  consolidado: boolean
  nombre: string                  // para el título y el archivo
}

export function partesReporte(r: ReporteBancos, vista: VistaReporte): PartesReporte {
  if (vista === 'consolidado') return { cuentas: [], consolidado: true, nombre: 'Consolidado' }
  if (vista === 'todo') return { cuentas: r.cuentas, consolidado: true, nombre: 'Todos los bancos' }
  const c = r.cuentas.find(x => x.id === vista)
  return { cuentas: c ? [c] : [], consolidado: false, nombre: c ? `${c.banco} ${c.nombre}` : '' }
}

const archivoSeguro = (t: string) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^A-Za-z0-9]+/g, '_').replace(/^_|_$/g, '').toLowerCase()

const monedas = (r: ReporteBancos) => (['HNL', 'USD'] as Moneda[]).filter(m => r.totales[m])

/* ── Imprimir / PDF ───────────────────────────────────────────── */
export function printReporteBancos(r: ReporteBancos, vista: VistaReporte, empresa: PrintEmpresa, logo?: string) {
  const { NAVY, BLUE } = coloresDocumento(empresa)
  const p = partesReporte(r, vista)
  const periodo   = periodoTexto(r.desde, r.hasta).toUpperCase()
  const remanente = `Remanente al ${fechaLarga(diaAnterior(r.desde))}`

  const seccion = (c: ReporteBancoCuenta) => {
    const filas = c.movimientos.map(m => `
      <tr>
        <td class="c">${fechaCorta(m.fecha)}</td><td>${esc(m.descripcion)}</td><td>${esc(detalleMovimiento(m))}</td>
        <td class="r">${m.ingreso ? din(m.ingreso, c.moneda) : ''}</td><td class="r">${m.egreso ? din(m.egreso, c.moneda) : ''}</td>
        <td class="r">${din(m.saldo, c.moneda)}</td><td class="c obs">${esc(m.referencia)}</td>
      </tr>`).join('')
    const reparto = [
      ['Disponible', c.disponible, 'disp'],
      ...c.apartados.map(a => [a.nombre, a.monto, '']),
      ['Total', c.saldo, 'tot'],
    ] as [string, number, string][]
    return `
    <div class="banco">
      <div class="bh"><b>${esc(tituloCuenta(c))}</b>${c.moneda === 'USD' ? ' (USD)' : ''}<span>${periodo}</span></div>
      <table>
        <thead><tr><th class="c" style="width:17mm">Fecha</th><th>Descripción</th><th style="width:30mm">Detalle</th>
          <th class="r" style="width:24mm">Ingresos</th><th class="r" style="width:24mm">Egresos</th><th class="r" style="width:26mm">Total</th>
          <th class="c" style="width:24mm">Observaciones</th></tr></thead>
        <tbody>
          <tr class="rem"><td></td><td>${remanente}</td><td></td><td class="r">${din(c.remanente, c.moneda)}</td><td></td><td class="r">${din(c.remanente, c.moneda)}</td><td></td></tr>
          ${filas || '<tr><td></td><td colspan="6" class="vacio">Sin movimientos en el período.</td></tr>'}
        </tbody>
        <tfoot><tr><td></td><td>SALDO EN BANCOS</td><td></td><td class="r">${din(c.remanente + c.ingresos, c.moneda)}</td>
          <td class="r">${din(c.egresos, c.moneda)}</td><td class="r">${din(c.saldo, c.moneda)}</td><td></td></tr></tfoot>
      </table>
      ${c.apartados.length ? `<table class="reparto">${reparto.map(([l, v, cls]) =>
        `<tr class="${cls}"><td>${esc(l)}</td><td class="r">${din(v, c.moneda)}</td></tr>`).join('')}</table>` : ''}
    </div>`
  }

  const distribucion = !p.consolidado ? '' : monedas(r).map(m => {
    const cs = r.cuentas.filter(c => c.moneda === m)
    const t  = r.totales[m]!
    const fila = (l: string, v: number, cls = '') => `<tr class="${cls}"><td>${esc(l)}</td><td class="r">${din(v, m)}</td></tr>`
    const resumen = `
    <div class="banco">
      <div class="bh"><b>Consolidado de bancos${m === 'USD' ? ' (dólares)' : ''}</b><span>${periodo}</span></div>
      <table>
        <thead><tr><th>Banco</th><th class="r">Remanente</th><th class="r">Ingresos</th><th class="r">Egresos</th><th class="r">Saldo</th><th class="r">Apartados</th><th class="r">Disponible</th></tr></thead>
        <tbody>${cs.map(c => `<tr><td>${esc(c.banco)} · ${esc(c.nombre)}<br><span class="obs">${esc(c.numero || `•••• ${c.ultimos4}`)}</span></td>
          <td class="r">${din(c.remanente, m)}</td><td class="r">${din(c.ingresos, m)}</td><td class="r">${din(c.egresos, m)}</td>
          <td class="r">${din(c.saldo, m)}</td><td class="r">${din(c.total_apartado, m)}</td><td class="r"><b>${din(c.disponible, m)}</b></td></tr>`).join('')}</tbody>
        <tfoot><tr><td>TOTAL</td><td class="r">${din(cs.reduce((x, c) => x + c.remanente, 0), m)}</td><td class="r">${din(cs.reduce((x, c) => x + c.ingresos, 0), m)}</td>
          <td class="r">${din(cs.reduce((x, c) => x + c.egresos, 0), m)}</td><td class="r">${din(t.saldo, m)}</td><td class="r">${din(t.apartado, m)}</td><td class="r">${din(t.disponible, m)}</td></tr></tfoot>
      </table>
    </div>`
    const apartados = cs.flatMap(c => c.apartados.map(a => fila(`${a.nombre} · ${c.banco}`, a.monto)))
    return `${resumen}
    <table class="dist">
      <thead><tr><th colspan="2">Distribución de disponible en bancos al ${fechaLarga(r.hasta)}${m === 'USD' ? ' (dólares)' : ''}</th></tr></thead>
      <tbody>
        <tr class="sec"><td colspan="2">Disponible</td></tr>
        ${cs.map(c => fila(`${c.banco} · ${c.nombre}`, c.disponible)).join('')}
        ${fila('Sub total disponible', t.disponible, 'sub')}
        ${apartados.length ? `<tr class="sec"><td colspan="2">Apartados</td></tr>${apartados.join('')}${fila('Sub total en apartados', t.apartado, 'sub')}` : ''}
        ${fila('Total en bancos', t.saldo, 'tot')}
      </tbody>
    </table>`
  }).join('')

  const html = `<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Reporte de bancos · ${esc(p.nombre)} · ${esc(periodo)}</title>
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; color: #222; background: #eef1f5; font-size: 10px; }
    .page { width: 216mm; margin: 10mm auto; background: #fff; padding: 12mm; }
    .top { display: flex; justify-content: space-between; align-items: flex-end; gap: 10mm; border-bottom: 2px solid ${NAVY}; padding-bottom: 6px; margin-bottom: 10px; }
    .top img { max-height: 18mm; max-width: 55mm; object-fit: contain; display: block; margin-bottom: 3px; }
    .top .razon { font-size: 13px; font-weight: 800; text-transform: uppercase; }
    .top h1 { font-size: 16px; color: ${NAVY}; text-align: right; }
    .top .sub { text-align: right; font-size: 11px; color: #444; margin-top: 2px; }
    .banco { margin-bottom: 12px; break-inside: avoid; }
    .bh { background: ${NAVY}; color: #fff; padding: 5px 8px; font-size: 11px; display: flex; justify-content: space-between; gap: 8px; }
    .bh span { font-weight: 700; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #f1f4f8; color: #444; font-size: 8.5px; text-transform: uppercase; letter-spacing: .3px; padding: 4px 5px; text-align: left; border-bottom: 1px solid #cfd6df; }
    td { border-bottom: 1px solid #e5e7eb; padding: 3.5px 5px; font-size: 9.5px; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; } .c { text-align: center; }
    .obs { font-family: monospace; font-size: 9px; }
    .rem td { color: #555; font-style: italic; }
    .vacio { color: #999; font-style: italic; }
    tfoot td { background: ${NAVY}; color: #fff; font-weight: 800; border: 0; }
    .reparto { width: 75mm; margin: 4px 0 0 auto; }
    .reparto td { background: #fff6c2; border-bottom: 1px solid #f0e08a; font-weight: 700; }
    .reparto .disp td { color: #166534; }
    .reparto .tot td { background: #fde68a; }
    .dist { width: 130mm; margin: 14px auto 0; break-inside: avoid; border: 1px solid #cfd6df; }
    .dist th { background: ${NAVY}; color: #fff; font-size: 10px; text-align: center; padding: 6px; }
    .dist .sec td { background: #f1f4f8; font-weight: 800; text-transform: uppercase; font-size: 8.5px; color: ${NAVY}; }
    .dist .sub td { background: #fff6c2; font-weight: 800; }
    .dist .tot td { background: #fde68a; font-weight: 900; font-size: 11px; }
    .no-print { text-align: center; margin: 10px; }
    .no-print button { background: ${BLUE}; color: #fff; border: 0; border-radius: 8px; padding: 10px 18px; font-size: 14px; cursor: pointer; }
    @media print {
      body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .page { margin: 0; width: auto; padding: 0; }
      .no-print { display: none; }
      @page { size: letter; margin: 10mm; }
    }
  </style></head><body>
  <div class="no-print"><button onclick="window.print()">🖨️ Guardar / Imprimir PDF</button></div>
  <div class="page">
    <div class="top">
      <div>${logo ? `<img src="${logo}" alt="Logo">` : ''}<div class="razon">${esc(empresa.nombre_legal || empresa.nombre)}</div></div>
      <div><h1>REPORTE DE BANCOS</h1><div class="sub">${esc(p.nombre.toUpperCase())}<br>${periodo}</div></div>
    </div>
    ${p.cuentas.map(seccion).join('')}
    ${distribucion}
  </div></body></html>`

  const url = URL.createObjectURL(new Blob([html], { type: 'text/html; charset=utf-8' }))
  const win = window.open(url, '_blank')
  if (!win) alert('El navegador bloqueó la ventana emergente. Por favor, permite las ventanas emergentes para este sitio.')
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

/* ── Excel ────────────────────────────────────────────────────── */
export async function exportarReporteBancos(r: ReporteBancos, vista: VistaReporte, empresa: PrintEmpresa) {
  const p = partesReporte(r, vista)
  const { default: ExcelJS } = await import('exceljs')
  const { NAVY } = coloresDocumento(empresa)
  const argb = (hex: string) => 'FF' + hex.replace('#', '').toUpperCase()
  const relleno = (hex: string) => ({ type: 'pattern' as const, pattern: 'solid' as const, fgColor: { argb: argb(hex) } })
  const periodo = periodoTexto(r.desde, r.hasta).toUpperCase()

  const wb = new ExcelJS.Workbook()
  const ws = wb.addWorksheet(p.consolidado && !p.cuentas.length ? 'Consolidado' : 'Bancos')
  ws.columns = [{ width: 16 }, { width: 42 }, { width: 22 }, { width: 16 }, { width: 18 }, { width: 18 }, { width: 18 }, { width: 16 }]
  const formato = (m: Moneda) => `"${simbolo(m)}" #,##0.00;[Red]-"${simbolo(m)}" #,##0.00`

  const titulo = ws.addRow([empresa.nombre_legal || empresa.nombre])
  titulo.font = { bold: true, size: 14, color: { argb: argb(NAVY) } }
  ws.addRow([`Reporte de bancos · ${p.nombre} · ${periodo}`]).font = { bold: true, size: 11 }
  ws.addRow([])

  for (const c of p.cuentas) {
    const fmt = formato(c.moneda)
    const h = ws.addRow([`${tituloCuenta(c)}${c.moneda === 'USD' ? ' (USD)' : ''}`, '', '', '', '', periodo])
    ws.mergeCells(h.number, 1, h.number, 5)
    ws.mergeCells(h.number, 6, h.number, 7)
    h.eachCell({ includeEmpty: true }, cell => { cell.fill = relleno(NAVY); cell.font = { bold: true, color: { argb: 'FFFFFFFF' } } })
    h.getCell(6).alignment = { horizontal: 'right' }

    const enc = ws.addRow(['Fecha', 'Descripción', 'Detalle', 'Ingresos', 'Egresos', 'Total', 'Observaciones'])
    enc.eachCell(cell => { cell.font = { bold: true, size: 9 }; cell.fill = relleno('#F1F4F8') })

    const rem = ws.addRow(['', `Remanente al ${fechaLarga(diaAnterior(r.desde))}`, '', c.remanente, null, c.remanente, ''])
    rem.font = { italic: true }
    for (const m of c.movimientos) {
      ws.addRow([fechaCorta(m.fecha), m.descripcion, detalleMovimiento(m), m.ingreso || null, m.egreso || null, m.saldo, m.referencia ?? ''])
    }
    const pie = ws.addRow(['', 'SALDO EN BANCOS', '', c.remanente + c.ingresos, c.egresos, c.saldo, ''])
    pie.eachCell({ includeEmpty: true }, cell => { cell.fill = relleno(NAVY); cell.font = { bold: true, color: { argb: 'FFFFFFFF' } } })
    for (let i = enc.number + 1; i <= pie.number; i++) for (const col of [4, 5, 6]) ws.getRow(i).getCell(col).numFmt = fmt

    if (c.apartados.length) {
      const reparto: [string, number, string][] = [['Disponible', c.disponible, '#FFF6C2'], ...c.apartados.map(a => [a.nombre, a.monto, '#FFF6C2'] as [string, number, string]), ['Total', c.saldo, '#FDE68A']]
      for (const [l, v, color] of reparto) {
        const row = ws.addRow(['', '', '', '', l, v])
        for (const col of [5, 6]) { row.getCell(col).fill = relleno(color); row.getCell(col).font = { bold: true } }
        row.getCell(6).numFmt = fmt
      }
    }
    ws.addRow([])
  }

  for (const m of p.consolidado ? monedas(r) : []) {
    const fmt = formato(m)
    const t = r.totales[m]!
    const cs = r.cuentas.filter(c => c.moneda === m)

    const hr = ws.addRow([`Consolidado de bancos${m === 'USD' ? ' (dólares)' : ''}`, '', '', '', '', periodo])
    ws.mergeCells(hr.number, 1, hr.number, 5)
    ws.mergeCells(hr.number, 6, hr.number, 7)
    hr.eachCell({ includeEmpty: true }, cell => { cell.fill = relleno(NAVY); cell.font = { bold: true, color: { argb: 'FFFFFFFF' } } })
    hr.getCell(6).alignment = { horizontal: 'right' }
    const er = ws.addRow(['Banco', 'Cuenta', 'Remanente', 'Ingresos', 'Egresos', 'Saldo', 'Apartados', 'Disponible'])
    er.eachCell(cell => { cell.font = { bold: true, size: 9 }; cell.fill = relleno('#F1F4F8') })
    for (const c of cs) {
      ws.addRow([c.banco, `${c.nombre} · ${c.numero || `•••• ${c.ultimos4}`}`, c.remanente, c.ingresos, c.egresos, c.saldo, c.total_apartado, c.disponible])
    }
    const tr = ws.addRow(['TOTAL', '', cs.reduce((x, c) => x + c.remanente, 0), cs.reduce((x, c) => x + c.ingresos, 0), cs.reduce((x, c) => x + c.egresos, 0), t.saldo, t.apartado, t.disponible])
    tr.eachCell({ includeEmpty: true }, cell => { cell.fill = relleno(NAVY); cell.font = { bold: true, color: { argb: 'FFFFFFFF' } } })
    for (let i = er.number + 1; i <= tr.number; i++) for (let col = 3; col <= 8; col++) ws.getRow(i).getCell(col).numFmt = fmt
    ws.addRow([])

    const h = ws.addRow(['', `Distribución de disponible en bancos al ${fechaLarga(r.hasta)}${m === 'USD' ? ' (dólares)' : ''}`])
    ws.mergeCells(h.number, 2, h.number, 4)
    h.getCell(2).fill = relleno(NAVY); h.getCell(2).font = { bold: true, color: { argb: 'FFFFFFFF' } }
    const fila = (l: string, v: number | null, estilo?: 'sec' | 'sub' | 'tot') => {
      const row = ws.addRow(['', l, '', v])
      row.getCell(4).numFmt = fmt
      if (estilo === 'sec') row.getCell(2).font = { bold: true, color: { argb: argb(NAVY) } }
      if (estilo === 'sub' || estilo === 'tot') {
        for (const col of [2, 3, 4]) { row.getCell(col).fill = relleno(estilo === 'tot' ? '#FDE68A' : '#FFF6C2'); row.getCell(col).font = { bold: true } }
      }
    }
    fila('DISPONIBLE', null, 'sec')
    cs.forEach(c => fila(`${c.banco} · ${c.nombre}`, c.disponible))
    fila('Sub total disponible', t.disponible, 'sub')
    const aps = cs.flatMap(c => c.apartados.map(a => [`${a.nombre} · ${c.banco}`, a.monto] as const))
    if (aps.length) {
      fila('APARTADOS', null, 'sec')
      aps.forEach(([l, v]) => fila(l, v))
      fila('Sub total en apartados', t.apartado, 'sub')
    }
    fila('Total en bancos', t.saldo, 'tot')
    ws.addRow([])
  }

  const buffer = await wb.xlsx.writeBuffer()
  const url = URL.createObjectURL(new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }))
  const a = document.createElement('a')
  a.href = url
  a.download = `reporte_bancos_${archivoSeguro(p.nombre)}_${r.desde}_${r.hasta}.xlsx`
  document.body.appendChild(a)
  a.click()
  document.body.removeChild(a)
  URL.revokeObjectURL(url)
}
