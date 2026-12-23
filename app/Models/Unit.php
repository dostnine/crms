<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Unit extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        'service_id',  
        'unit_name',
    ];
    public function service(){
        return $this->belongsTo(Services::class, 'services_id');
    }

    // The units a report lists: the current ones, and the deleted ones that
    // clients rated, so past reports still add up.
    public function scopeForReports($query){
        return $query->withTrashed()->where(function ($q) {
            $q->whereNull('units.deleted_at')
                ->orWhereExists(function ($forms) {
                    $forms->selectRaw('1')
                        ->from('c_s_f_forms')
                        ->whereColumn('c_s_f_forms.unit_id', 'units.id');
                });
        });
    }

    public function sub_units(){
        return $this->hasMany(SubUnit::class);
    }

    
    // public function unit_pstos(){
    //     return $this->hasMany(UnitPsto::class);
    // }

    
    public function pstos(){ 
        return $this->belongsToMany(psto::class, 'unit_pstos', 'unit_id', 'psto_id');
    }

    




}
