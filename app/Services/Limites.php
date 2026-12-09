<?php

namespace App\Services;

use App\Enums\ServicoStatus;
use App\Models\Cliente;
use App\Models\Conta;
use App\Models\Convite;
use App\Models\FatCliente;
use App\Models\FatDocumento;
use App\Models\Plano;
use App\Models\Servico;
use App\Support\ContaActual;

/**
 * What the current conta's plan allows. Limits only stop new things being
 * added: nothing is ever hidden or deleted when a conta goes back to Grátis.
 */
class Limites
{
    public function conta(): ?Conta
    {
        return ContaActual::get();
    }

    public function plano(): Plano
    {
        return $this->conta()?->planoEfectivo() ?? Plano::gratis();
    }

    /** The counted limits and switches that apply to the current conta's kind of plan. */
    public function limitesDoPlano(): array
    {
        return Plano::limitesDe($this->conta()?->tipo);
    }

    public function funcoesDoPlano(): array
    {
        return Plano::funcoesDe($this->conta()?->tipo);
    }

    public function uso(string $chave): int
    {
        return match ($chave) {
            'clientes' => Cliente::query()->count(),
            'servicos' => Servico::query()->whereNotIn('status', [ServicoStatus::Cancelado])->count(),
            'membros' => $this->conta()
                ? $this->conta()->membros()->count() + Convite::query()->where('conta_id', $this->conta()->id)->pendentes()->count()
                : 0,
            'fat_clientes' => FatCliente::query()->count(),
            'fat_documentos' => FatDocumento::query()
                ->whereIn('tipo', [FatDocumento::FATURA, FatDocumento::PROFORMA])->whereNotNull('numero')
                ->whereBetween('emitido_em', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            default => 0,
        };
    }

    /** How many more can be added (null = no limit). */
    public function restante(string $chave): ?int
    {
        $limite = $this->plano()->limite($chave);

        return $limite === null ? null : max(0, $limite - $this->uso($chave));
    }

    public function pode(string $chave, int $mais = 1): bool
    {
        $restante = $this->restante($chave);

        return $restante === null || $restante >= $mais;
    }

    public function permite(string $funcao): bool
    {
        return $this->plano()->permite($funcao);
    }

    /** The toast shown when a limit stops an action. */
    public function aviso(string $chave): array
    {
        return ['title' => 'Limite do plano '.$this->plano()->nome, 'body' => $this->motivo($chave), 'tone' => 'warning'];
    }

    /** One sentence saying what the plan stops and where to change it. */
    public function motivo(string $chave): string
    {
        $nomes = Plano::LIMITES_FAT + Plano::FUNCOES_FAT + Plano::LIMITES + Plano::FUNCOES;
        $nome = mb_strtolower($nomes[$chave] ?? $chave);
        $limite = $this->plano()->limite($chave);

        return $limite !== null
            ? "O plano {$this->plano()->nome} inclui até {$limite} {$nome}. Escolhe um plano maior em Plano para continuar."
            : "O plano {$this->plano()->nome} não inclui: {$nome}. Vê os planos em Plano.";
    }
}
