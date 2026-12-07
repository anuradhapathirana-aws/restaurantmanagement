<?php

namespace App\Core\Filament\Pages;

use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Core\Scheduling\Actions\ScheduleSettingChange;
use App\Core\Settings\Actions\ResetSetting;
use App\Core\Settings\Actions\UpdateSetting;
use App\Core\Settings\ResolvedSettings;
use App\Core\Settings\SettingDefinition;
use App\Core\Settings\SettingsAccess;
use App\Core\Settings\SettingsCatalogue;
use App\Core\Settings\SettingsRepository;
use App\Core\Settings\SettingType;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Admin → POS settings (configuration-plan §3): one tab per settings group and a level
 * switcher (Installation / Outlet / Terminal). Each field says where its value comes
 * from and can be reset to the inherited value. Saving writes only the fields that
 * changed, so an unchanged inherited value is never copied down a level.
 * "Apply from" turns the save into a scheduled change.
 *
 * @property-read Schema $form
 * @property-read Schema $targetForm
 */
class PosSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'POS settings';

    protected static ?string $slug = 'pos-settings';

    /** @var array{scope?: string, outlet_id?: string|null, terminal_id?: string|null, apply_at?: string|null} */
    public array $target = [];

    /** @var array<string, mixed> */
    public ?array $data = [];

    private ?ResolvedSettings $resolvedSettings = null;

    private ?string $resolvedFor = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(SettingsAccess::class)->canManage($user);
    }

    public function mount(): void
    {
        // Managers can only change outlet and terminal values, so they start at their outlet.
        $startAtOutlet = ! $this->user()->hasRole('admin');
        $this->targetForm->fill([
            'scope' => $startAtOutlet ? SettingScope::Outlet->value : SettingScope::Global->value,
            'outlet_id' => $startAtOutlet ? Outlet::query()->where('is_active', true)->orderBy('sort')->value('id') : null,
            'terminal_id' => null,
            'apply_at' => null,
        ]);
        $this->loadValues();
    }

    /** Save and Undo sit in the page header, so they never need a scroll. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('undo')
                ->label('Undo changes')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (): bool => $this->hasTarget())
                ->action(fn () => $this->loadValues()),
            Action::make('save')
                ->label(fn (): string => filled($this->target['apply_at'] ?? null) ? 'Schedule changes' : 'Save')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (): bool => $this->hasTarget())
                ->keyBindings(['mod+s'])
                ->action(fn () => $this->save()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('targetForm'),
            EmbeddedSchema::make('form'),
        ]);
    }

    /** The page's filter bar: which level is being changed, and when the changes apply. */
    public function targetForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('target')
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                    ->schema([
                        Select::make('scope')
                            ->label('Change the settings of')
                            ->options([
                                SettingScope::Global->value => 'The whole installation',
                                SettingScope::Outlet->value => 'One outlet',
                                SettingScope::Terminal->value => 'One terminal',
                            ])
                            ->selectablePlaceholder(false)
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn () => $this->loadValues()),
                        Select::make('outlet_id')
                            ->label('Outlet')
                            ->options(fn (): array => Outlet::query()->orderBy('sort')->pluck('name', 'id')->all())
                            ->native(false)
                            ->visible(fn (): bool => $this->scope() === SettingScope::Outlet)
                            ->live()
                            ->afterStateUpdated(fn () => $this->loadValues()),
                        Select::make('terminal_id')
                            ->label('Terminal')
                            ->options(fn (): array => Terminal::query()->orderBy('code')->get(['id', 'code', 'name'])
                                ->mapWithKeys(fn (Terminal $terminal): array => [$terminal->id => "{$terminal->code} · {$terminal->name}"])
                                ->all())
                            ->native(false)
                            ->visible(fn (): bool => $this->scope() === SettingScope::Terminal)
                            ->live()
                            ->afterStateUpdated(fn () => $this->loadValues()),
                        DateTimePicker::make('apply_at')
                            ->label('Apply from')
                            ->placeholder('Now')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'Leave empty to save now. With a date and time, the changes wait in Scheduled changes until then.')
                            ->seconds(false)
                            ->native(false)
                            ->minDate(now())
                            ->live()
                            ->visible(fn (): bool => $this->hasTarget())
                            ->columnStart(['xl' => 4]),
                    ]),
            ]);
    }

    public function form(Schema $schema): Schema
    {
        $catalogue = app(SettingsCatalogue::class);
        $tabs = [];

        foreach ($catalogue->groups() as $group) {
            $definitions = $group->definitions();
            $tabs[] = Tab::make($group->label())
                ->icon(self::groupIcon($group->name()))
                ->visible(fn (): bool => $this->hasTarget() && array_filter($definitions, fn (SettingDefinition $d): bool => $d->allows($this->scope())) !== [])
                ->columns(['default' => 1, 'lg' => 2, '2xl' => 3])
                ->schema(array_map(fn (SettingDefinition $definition): Field => $this->field($definition), $definitions));
        }

        return $schema
            ->statePath('data')
            ->components([
                Form::make([
                    Tabs::make('groups')->tabs($tabs)->vertical()->persistTabInQueryString(),
                ])->livewireSubmitHandler('save'),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $user = $this->user();
        $access = app(SettingsAccess::class);
        $scope = $this->scope();
        $resolved = $this->resolved();
        $applyAt = filled($this->target['apply_at'] ?? null) ? CarbonImmutable::parse($this->target['apply_at']) : null;

        $changes = [];
        foreach (app(SettingsCatalogue::class)->definitions() as $fullKey => $definition) {
            $field = self::fieldName($fullKey);
            if (! array_key_exists($field, $state) || ! $access->canEdit($user, $definition, $scope)) {
                continue;
            }

            $value = $this->fromFormState($definition, $state[$field]);
            if (! $this->differs($definition, $value, $resolved->get($fullKey))) {
                continue;
            }
            $changes[$fullKey] = $value;
        }

        if ($changes === []) {
            Notification::make()->title('Nothing changed.')->info()->send();

            return;
        }

        // All or nothing: one bad value saves none of the others.
        DB::transaction(function () use ($changes, $applyAt, $scope, $user): void {
            foreach ($changes as $fullKey => $value) {
                try {
                    $applyAt === null
                        ? app(UpdateSetting::class)->handle($fullKey, $value, $scope, $this->scopeRef(), $user)
                        : app(ScheduleSettingChange::class)->handle($fullKey, $value, $applyAt, $user, $scope, $this->scopeRef());
                } catch (ValidationException $e) {
                    // Show the message on the field it is about.
                    $field = array_key_exists('apply_at', $e->errors()) ? 'target.apply_at' : 'data.'.self::fieldName($fullKey);
                    $message = collect($e->errors())->flatten()->first();
                    throw ValidationException::withMessages([$field => is_string($message) ? $message : 'This value can\'t be saved.']);
                }
            }
        });

        $count = count($changes);
        $what = $count === 1 ? '1 change' : "{$count} changes";
        $applyAt === null
            ? Notification::make()->title("Saved {$what}. The terminals reload them now.")->success()->send()
            : Notification::make()->title("Scheduled {$what} for ".$applyAt->format('D j M, H:i').'.')->success()->send();

        $this->target['apply_at'] = null;
        $this->loadValues();
    }

    /** Fill the form with the values that apply at the chosen level. */
    public function loadValues(): void
    {
        $this->resolvedSettings = null;

        if (! $this->hasTarget()) {
            $this->form->fill([]);

            return;
        }

        $resolved = $this->resolved();
        $state = [];
        foreach (app(SettingsCatalogue::class)->definitions() as $fullKey => $definition) {
            $state[self::fieldName($fullKey)] = $this->toFormState($definition, $resolved->get($fullKey));
        }

        $this->form->fill($state);
    }

    private function field(SettingDefinition $definition): Field
    {
        $fullKey = $definition->fullKey();

        $field = match (true) {
            $definition->type === SettingType::Bool => Toggle::make(self::fieldName($fullKey)),
            $definition->image => FileUpload::make(self::fieldName($fullKey))
                ->image()
                ->disk('public')
                ->directory('branding')
                ->visibility('public')
                ->maxSize(2048),
            $definition->options !== null => Select::make(self::fieldName($fullKey))
                ->options($definition->optionsWithLabels())
                ->selectablePlaceholder(false),
            $definition->type === SettingType::Int => TextInput::make(self::fieldName($fullKey))
                ->integer()
                ->minValue($definition->min)
                ->maxValue($definition->max),
            in_array($definition->type, [SettingType::Decimal, SettingType::Money], true) => TextInput::make(self::fieldName($fullKey))
                ->regex('/^\d+(\.\d{1,2})?$/')
                ->validationMessages(['regex' => 'Use a number with at most 2 decimals.']),
            $definition->type === SettingType::Time => TimePicker::make(self::fieldName($fullKey))
                ->seconds(false)
                ->format('H:i'),
            $definition->type === SettingType::List => TagsInput::make(self::fieldName($fullKey))
                ->nestedRecursiveRules($definition->itemType === SettingType::Money ? ['regex:/^\d+(\.\d{1,2})?$/'] : ['max:200'])
                ->reorderable(),
            default => TextInput::make(self::fieldName($fullKey))->maxLength(1000),
        };

        $required = ! $definition->nullable && $definition->type !== SettingType::Bool && $definition->type !== SettingType::List;
        if ($required && $field instanceof TextInput && $definition->type === SettingType::String) {
            // Laravel's "required" refuses a value of only spaces, but a single space is a real
            // thousand separator: refuse only an empty value, and keep the required marker.
            $required = false;
            $field->markAsRequired()->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === null || $value === '') {
                    $fail('The :attribute field is required.');
                }
            });
        }

        return $field
            ->label($definition->label)
            ->hintIcon($definition->help === null ? null : Heroicon::OutlinedInformationCircle, $definition->help)
            ->required($required)
            ->visible(fn (): bool => $definition->allows($this->scope()))
            ->disabled(fn (): bool => ! app(SettingsAccess::class)->canEdit($this->user(), $definition, $this->scope()))
            ->hint(fn (): string => $this->sourceText($definition))
            ->hintColor(fn (): string => $this->resolved()->source($fullKey) === $this->scope() ? 'primary' : 'gray')
            ->hintAction(
                Action::make('reset')
                    ->label('Reset to inherited')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->iconButton()
                    ->tooltip('Reset to inherited')
                    ->visible(fn (): bool => $this->resolved()->source($fullKey) === $this->scope()
                        && app(SettingsAccess::class)->canEdit($this->user(), $definition, $this->scope()))
                    ->requiresConfirmation()
                    ->modalHeading("Reset {$definition->label}?")
                    ->modalDescription('The value set here is removed, and the value from the level above applies again.')
                    ->action(function () use ($fullKey, $definition): void {
                        if (! app(SettingsAccess::class)->canEdit($this->user(), $definition, $this->scope())) {
                            abort(403);
                        }
                        app(ResetSetting::class)->handle($fullKey, $this->scope(), $this->scopeRef(), $this->user());
                        Notification::make()->title("{$definition->label} reset to inherited.")->success()->send();
                        $this->loadValues();
                    }),
            );
    }

    private function sourceText(SettingDefinition $definition): string
    {
        $source = $this->resolved()->source($definition->fullKey());

        return match (true) {
            $source === $this->scope() => 'Set here',
            $source === null => 'Default',
            default => "Inherited from {$source->getLabel()}",
        };
    }

    private function toFormState(SettingDefinition $definition, mixed $value): mixed
    {
        return match (true) {
            $definition->type === SettingType::Bool => (bool) $value,
            $definition->type === SettingType::List => array_values(array_map('strval', (array) $value)),
            default => $value,
        };
    }

    private function fromFormState(SettingDefinition $definition, mixed $value): mixed
    {
        // Trim, but keep a value that is only spaces: a single space is a real thousand separator.
        if (is_string($value) && trim($value) !== '') {
            $value = trim($value);
        }
        if ($value === '' || $value === []) {
            $value = $definition->type === SettingType::List ? [] : null;
        }
        if (is_array($value) && $definition->type !== SettingType::List) {
            $value = array_values($value)[0] ?? null; // a single file upload
        }
        if ($definition->type === SettingType::Time && is_string($value)) {
            $value = substr($value, 0, 5);
        }
        if ($definition->type === SettingType::Bool) {
            $value = (bool) $value;
        }

        return $value;
    }

    /** Compare in stored form, so "10" and "10.00" count as the same money value. */
    private function differs(SettingDefinition $definition, mixed $new, mixed $current): bool
    {
        try {
            return $definition->normalize($new) !== $definition->normalize($current);
        } catch (ValidationException) {
            return true; // let UpdateSetting report the problem on the field
        }
    }

    /**
     * Every field's hint asks for these, so they are looked up once per request and
     * target (private, so Livewire never sends them to the browser). Cleared on reload.
     */
    private function resolved(): ResolvedSettings
    {
        $target = $this->scope()->value.'|'.$this->scopeRef();
        if ($this->resolvedFor === $target && $this->resolvedSettings !== null) {
            return $this->resolvedSettings;
        }

        $repository = app(SettingsRepository::class);
        $this->resolvedFor = $target;

        return $this->resolvedSettings = match ($this->scope()) {
            SettingScope::Global => $repository->for(),
            SettingScope::Outlet => $repository->for(Outlet::query()->findOrFail($this->scopeRef())),
            SettingScope::Terminal => $repository->for(Terminal::query()->findOrFail($this->scopeRef())),
        };
    }

    private function scope(): SettingScope
    {
        return SettingScope::tryFrom((string) ($this->target['scope'] ?? '')) ?? SettingScope::Global;
    }

    private function scopeRef(): ?string
    {
        return match ($this->scope()) {
            SettingScope::Global => null,
            SettingScope::Outlet => $this->target['outlet_id'] ?? null,
            SettingScope::Terminal => $this->target['terminal_id'] ?? null,
        };
    }

    private function hasTarget(): bool
    {
        return $this->scope() === SettingScope::Global || filled($this->scopeRef());
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private static function groupIcon(string $group): Heroicon
    {
        return match ($group) {
            'business' => Heroicon::OutlinedBuildingOffice2,
            'locale' => Heroicon::OutlinedLanguage,
            'money' => Heroicon::OutlinedBanknotes,
            'tax' => Heroicon::OutlinedReceiptPercent,
            'discounts' => Heroicon::OutlinedTag,
            'orders' => Heroicon::OutlinedClipboardDocumentList,
            'receipts' => Heroicon::OutlinedPrinter,
            'cashup' => Heroicon::OutlinedCalculator,
            'security' => Heroicon::OutlinedLockClosed,
            'privacy' => Heroicon::OutlinedEyeSlash,
            'device' => Heroicon::OutlinedComputerDesktop,
            default => Heroicon::OutlinedCog6Tooth,
        };
    }

    /** Field names can't contain dots (they would nest the form state). */
    private static function fieldName(string $fullKey): string
    {
        return str_replace('.', '__', $fullKey);
    }
}
