<?php

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;

/**
 * ชื่อต่อท้ายของนายจ้าง (name_suffix) ต้องติดไปกับชื่อทุกที่ (2026-12-21 เจ้าของ)
 *
 * ชื่อไทยของนายจ้างต่อท้าย "(ชื่อต่อท้าย)" ให้เองใน Employer::employerNameTh() — แต่ทำได้เฉพาะเมื่อโหลดช่อง name_suffix มาด้วย
 * หลายหน้าเลือกโหลดแค่บางช่อง เช่น get(['id','employerNameTh','employerNameEn']) / with('employer:id,employerNameTh')
 * / pluck('employerNameTh','id') → ชื่อต่อท้ายหาย นายจ้างที่ชื่อหลักซ้ำกันจึงแยกไม่ออก
 * ตัวนี้แก้ที่ต้นทางครั้งเดียว: เลือกช่องชื่อเมื่อไร ดึง name_suffix มาด้วยเสมอ · ค้นชื่อนายจ้าง (like) = ค้นชื่อต่อท้ายด้วย
 */
class EmployerBuilder extends Builder
{
    private const NAMES = ['employerNameTh', 'employerNameEn'];

    public function getModels($columns = ['*'])
    {
        if ($this->query->columns === null) {
            $columns = $this->withSuffix((array) $columns);
        } else {
            $this->query->columns = $this->withSuffix($this->query->columns);
        }

        return parent::getModels($columns);
    }

    public function pluck($column, $key = null)
    {
        $col = is_string($column) ? $this->bare($column) : null;
        if ($col === 'employerNameTh' && empty($this->query->groups)) {
            $q = clone $this;
            $q->query->columns = null;
            $keyCol = $key ?? null;
            $models = $q->get(array_values(array_filter([$this->qualify('id'), $this->qualify('employerNameTh'), $this->qualify('name_suffix'),
                $keyCol && $this->bare($keyCol) !== 'id' ? $keyCol : null])));

            return $models->pluck('employerNameTh', $keyCol ? $this->bare($keyCol) : null);
        }

        return parent::pluck($column, $key);
    }

    /** ค้นชื่อนายจ้างแบบ like → เจอจากชื่อต่อท้ายด้วย (เช่น พิมพ์ "สาขา 2") */
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if (is_string($column) && func_num_args() >= 3 && is_string($operator) && in_array(strtolower($operator), ['like', 'ilike'], true)
            && in_array($this->bare($column), self::NAMES, true)) {
            $suffix = str_contains($column, '.') ? substr($column, 0, strrpos($column, '.')).'.name_suffix' : 'name_suffix';

            // ใช้ query ชั้นล่าง ไม่วนกลับมาที่ตัวนี้ซ้ำ
            return parent::where(fn ($w) => $w->getQuery()->where($column, $operator, $value)->orWhere($suffix, $operator, $value), null, null, $boolean);
        }

        return parent::where(...func_get_args());
    }

    private function withSuffix(array $cols): array
    {
        if (! empty($this->query->groups) || $this->query->aggregate) {
            return $cols;
        }
        $hasName = false;
        foreach ($cols as $c) {
            if (! is_string($c)) {
                continue;
            }
            $b = $this->bare($c);
            if ($b === '*' || $b === 'name_suffix') {
                return $cols;
            }
            if (in_array($b, self::NAMES, true) && ! preg_match('/\s+as\s+/i', $c)) {
                $hasName = true;
            }
        }
        if ($hasName) {
            $cols[] = $this->qualify('name_suffix');
        }

        return $cols;
    }

    private function bare(string $c): string
    {
        $c = trim($c);

        return str_contains($c, '.') ? substr($c, strrpos($c, '.') + 1) : $c;
    }

    private function qualify(string $c): string
    {
        return $this->model->getTable().'.'.$c;
    }
}
