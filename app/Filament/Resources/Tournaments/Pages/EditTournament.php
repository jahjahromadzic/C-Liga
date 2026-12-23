<?php

namespace App\Filament\Resources\Tournaments\Pages;

use App\Enums\TournamentStatus;
use App\Filament\Resources\Tournaments\TournamentResource;
use App\League\ApprovalException;
use App\League\TournamentApproval;
use App\League\TournamentResult;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

class EditTournament extends EditRecord
{
    protected static string $resource = TournamentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->cardAction(),
            $this->approveAction(),
            $this->reopenAction(),
            // Only an empty tournament can be deleted: registrations and matches would be lost.
            DeleteAction::make()
                ->visible(fn (Tournament $record): bool => ! $record->registrations()->exists()
                    && ! $record->matches()->exists()),
        ];
    }

    /** Karton turnira (PDF), as the delegate sent it, with everything corrected since. */
    private function cardAction(): Action
    {
        return Action::make('card')
            ->label('Karton (PDF)')
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->visible(fn (Tournament $record): bool => $record->isHandedOver())
            ->url(fn (Tournament $record): string => route('delegate.submission.card', $record), shouldOpenInNewTab: true);
    }

    private function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Odobri')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Tournament $record): bool => $record->status === TournamentStatus::Submitted)
            ->modalHeading('Odobri turnir')
            ->modalDescription('Plasman i bodovi ispod ulaze u tabelu lige. Poslije toga se mogu mijenjati samo novac, organizator i napomena.')
            ->modalContent(fn (Tournament $record): View => view('filament.tournaments.approval-preview', [
                'results' => (new TournamentResult($record))->calculate(),
            ]))
            ->schema(fn (Tournament $record): array => $this->thirdPlaceField($record))
            ->modalSubmitActionLabel('Odobri')
            ->action(function (Action $action, Tournament $record, array $data): void {
                try {
                    (new TournamentApproval)->approve(
                        $record,
                        $this->currentUser(),
                        isset($data['third_place_entry_id']) ? (int) $data['third_place_entry_id'] : null,
                    );
                } catch (ApprovalException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Turnir je odobren i ušao je u tabelu lige.')->success()->send();
                $this->refreshFormData(['status']);
            });
    }

    private function reopenAction(): Action
    {
        return Action::make('reopen')
            ->label('Vrati na doradu')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (Tournament $record): bool => $record->isApproved())
            ->requiresConfirmation()
            ->modalHeading('Vrati turnir na doradu')
            ->modalDescription('Bodovi ovog turnira izlaze iz tabele lige dok ga ponovo ne odobrite.')
            ->modalSubmitActionLabel('Vrati na doradu')
            ->action(function (Action $action, Tournament $record): void {
                try {
                    (new TournamentApproval)->reopen($record);
                } catch (ApprovalException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Turnir je vraćen na doradu.')->warning()->send();
                $this->refreshFormData(['status']);
            });
    }

    /**
     * Shown only when there was no match for 3rd place and two teams lost in the semi-finals.
     *
     * @return array<int, Select>
     */
    private function thirdPlaceField(Tournament $record): array
    {
        $candidates = (new TournamentResult($record))->thirdPlaceCandidates();

        if (count($candidates) < 2) {
            return [];
        }

        $options = TournamentTeam::query()
            ->whereKey($candidates)
            ->with('team')
            ->get()
            ->mapWithKeys(fn (TournamentTeam $entry): array => [$entry->id => $entry->nameHere()])
            ->all();

        return [
            Select::make('third_place_entry_id')
                ->label('Trećeplasirana ekipa')
                ->helperText('Nije bilo utakmice za 3. mjesto. Izaberite ekipu po rezultatima turnira (čl. 14.6).')
                ->options($options)
                ->required(),
        ];
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }
}
