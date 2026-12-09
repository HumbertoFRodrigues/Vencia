{{-- Shared look of the invoicing PDFs. dompdf: tables for layout, no flexbox or grid. --}}
<style>
    @page { margin: 40px 44px 46px 44px; }
    * { box-sizing: border-box; }
    body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 9.5px; color: #111418; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    .topo td { vertical-align: top; }
    .topo .emitente { width: 52%; padding-right: 16px; }
    .topo .destinatario { width: 48%; padding-top: 86px; font-size: 10px; line-height: 1.55; }
    .logo { max-width: 250px; max-height: 92px; margin-bottom: 8px; }
    .empresa-nome { font-size: 17px; font-weight: bold; margin: 0 0 8px 0; }
    .emitente p { margin: 0; line-height: 1.5; font-size: 10px; }
    .via { font-size: 8.5px; font-weight: bold; margin: 22px 0 10px 0; }
    .titulo { font-size: 14px; font-weight: bold; margin: 0 0 6px 0; }
    .regua { border-top: 2px solid #111418; }
    .campos td { padding: 5px 8px 6px 0; vertical-align: top; width: 20%; }
    .campos .rotulo { font-weight: bold; font-size: 8.5px; border-bottom: 1px solid #c9ccd2; padding-bottom: 2px; margin-bottom: 2px; display: block; }
    .linhas { margin-top: 2px; }
    .linhas th { text-align: left; font-size: 8.5px; padding: 5px 6px 4px 0; border-top: 1px solid #111418; border-bottom: 1px solid #111418; }
    .linhas td { padding: 5px 6px 5px 0; vertical-align: top; border-bottom: 1px solid #dfe1e5; }
    .linhas .detalhe td { padding-top: 2px; padding-bottom: 2px; color: #2b2f36; }
    .d { text-align: right; }
    th.d { text-align: right; }
    .nowrap { white-space: nowrap; }
    .fundo { margin-top: 26px; }
    .fundo td { vertical-align: top; }
    .processado { font-size: 8px; color: #4a4f58; margin: 0 0 4px 0; }
    .impostos th { text-align: left; font-size: 8.5px; padding: 3px 6px 3px 0; border-bottom: 1px solid #c9ccd2; }
    .impostos td { padding: 3px 6px 3px 0; }
    .impostos-titulo { margin: 0; font-weight: bold; font-size: 8.5px; padding: 4px 0 3px 0; border-top: 1px solid #111418; }
    .totais td { padding: 3px 0; border-bottom: 1px solid #dfe1e5; }
    .totais .total td { border-top: 2px solid #111418; border-bottom: 0; padding-top: 7px; font-size: 14px; font-weight: bold; }
    .totais .total-mt td { border-bottom: 0; font-size: 9px; }
    .banco { margin-top: 16px; font-size: 9.5px; line-height: 1.5; }
    .banco strong { display: block; margin-bottom: 2px; }
    .notas { margin-top: 12px; font-size: 9px; line-height: 1.5; color: #2b2f36; }
    .marca { position: fixed; top: 300px; left: 20px; width: 100%; text-align: center; font-size: 84px; font-weight: bold; color: #c62828; opacity: .13; transform: rotate(-28deg); letter-spacing: 6px; }
    .anulacao { margin-top: 10px; padding: 6px 8px; border: 1px solid #c62828; color: #8e1c1c; font-size: 9px; }
    .rodape { margin-top: 18px; font-size: 8px; color: #4a4f58; }
    .frase { margin: 16px 0 12px 0; font-size: 10px; line-height: 1.5; }
    .recebido td { padding: 4px 0; }
    .recebido .grande td { border-top: 2px solid #111418; font-size: 14px; font-weight: bold; padding-top: 7px; }
    @if($previa)
        html { background: #e9ebef; }
        body { max-width: 794px; min-height: 1000px; margin: 12px auto; padding: 40px 44px 46px 44px; background: #fff; box-shadow: 0 1px 6px rgba(0, 0, 0, .18); font-size: 11px; }
        .marca { position: absolute; top: 380px; left: 0; }
        @media (max-width: 700px) { body { margin: 0; padding: 20px 16px; box-shadow: none; min-height: 0; } .topo td, .fundo td { display: block; width: auto !important; padding: 0 0 12px 0 !important; } .topo .destinatario { padding-top: 6px !important; } .campos td { display: inline-block; width: 46%; } .linhas { font-size: 10px; } }
    @endif
</style>
