<?php

namespace App\Models;

use App\Enums\Participation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Producer extends Model
{
    protected $fillable = [
        'name', 'slug', 'farmer_names', 'address', 'city', 'phone', 'email', 'website',
        'social_links', 'tagline', 'description', 'cover_photo', 'photos', 'documents',
        'product_types', 'labels', 'participation', 'cheque_payee', 'iban', 'siret',
        'user_id', 'is_published', 'icon', 'icon_color',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'photos' => 'array',
            'documents' => 'array',
            'product_types' => 'array',
            'labels' => 'array',
            'participation' => Participation::class,
            'is_published' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // L'adresse de la fiche publique est générée à partir du nom.
        static::saving(function (Producer $producer) {
            if (blank($producer->slug)) {
                $producer->slug = static::uniqueSlug($producer->name);
            }
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 2;
        while (static::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Producteurs attribués à ce référent (ROL-17). */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->whereHas('referents', fn (Builder $q) => $q->whereKey($user->id));
    }

    /** Producteurs dont l'utilisateur est un référent ou le producteur lui-même. */
    public function scopeManagedOrOwnedBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->managedBy($user)->orWhere('user_id', $user->id));
    }

    public function isManagedBy(User $user): bool
    {
        return $this->relationLoaded('referents')
            ? $this->referents->contains('id', $user->id)
            : $this->referents()->whereKey($user->id)->exists();
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /** Référents attribués par l'administrateur : en général un seul (ADM-11). */
    public function referents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'producer_referent')->withTimestamps()->orderBy('last_name');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('sort')->orderBy('name');
    }

    public function contractOffers(): HasMany
    {
        return $this->hasMany(ContractOffer::class);
    }

    public function groupPurchases(): HasMany
    {
        return $this->hasMany(GroupPurchase::class);
    }

    public function distributions(): BelongsToMany
    {
        return $this->belongsToMany(Distribution::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class);
    }

    /**
     * Pastille du producteur dans le calendrier : celle choisie sur sa fiche, sinon celle de son premier produit.
     *
     * @return array{0: ?string, 1: ?string} icône, couleur
     */
    public function calendarIcon(): array
    {
        if ($this->icon) {
            return [$this->icon, $this->icon_color];
        }

        // Le pain de la boulangerie plutôt que les pièces de ses montants d'engagement.
        $product = $this->products->sortBy('is_amount')->first(fn (Product $p) => $p->icon !== null) ?? $this->products->first();

        return [$product?->icon, $product?->icon_color];
    }

    public function coverUrl(): ?string
    {
        $path = $this->cover_photo ?? ($this->photos[0] ?? null);

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** @return list<string> */
    public function productTypeLabels(): array
    {
        return collect($this->product_types ?? [])
            ->map(fn ($key) => config("amap.product_types.$key", $key))
            ->values()->all();
    }
}
