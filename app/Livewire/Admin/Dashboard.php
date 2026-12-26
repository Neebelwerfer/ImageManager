<?php

namespace App\Livewire\Admin;

use App\Models\Image;
use App\Models\User;
use FilesystemIterator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[Layout('layouts.admin')]
class Dashboard extends Component
{

    public function UserCount()
    {
        return User::count();
    }

    public function ImageCount()
    {
        return Image::count();
    }

    // Private: a public Livewire method can be called from the browser with any argument (any path on the server).
    private function GetDirectorySize($path){
        $bytestotal = 0;
        $path = realpath($path);
        if($path!==false && $path!='' && file_exists($path)){
            foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $object){
                $bytestotal += $object->getSize();
            }
        }
        return $bytestotal;
    }

    // Read as a property ($this->sizeUsage) so the folders are walked once per render, not once per line that shows a number.
    #[Computed()]
    public function sizeUsage()
    {
        $available = intval(disk_total_space(storage_path('app')) / 1024 / 1024 / 1024);
        $imagesMegabytes = (float)$this->GetDirectorySize(storage_path('app/images')) / 1024 / 1024;
        $fullImagesMegabytes = (float)$this->GetDirectorySize(storage_path('app/originalImages')) / 1024 / 1024;
        // Added as numbers: number_format() text such as "1,234.56" is not a number once a folder passes 1000 MB.
        $used = $imagesMegabytes + $fullImagesMegabytes;
        $usedByImages = number_format($imagesMegabytes, 2);
        $usedByFullImages = number_format($fullImagesMegabytes, 2);

        $percent = ($used / $available) * 100;
        return ['used' => $used, 'free' => $available, 'percent' => $percent, 'usedByImages' => $usedByImages, 'usedByFullImages' => $usedByFullImages];

    }

    #[Computed()]
    public function memoryUsage(){
        return number_format((float)memory_get_usage() / 1024 / 1024, 2);
    }

    #[Computed()]
    public function softDeletedImages(){
        return Image::onlyTrashed()->count();
    }

    public function deleteSoftDeletedImages(){
        foreach (Image::onlyTrashed()->pluck('uuid') as $uuid) {
            // Skips an image its owner restored while this loop was running.
            Image::forceDeleteIfStillDeleted($uuid);
        }
    }

    public function render()
    {
        return view('livewire.admin.dashboard');
    }
}
