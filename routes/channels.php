<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('user.{id}', function ($user, $id) {
    return (string) $user->id_pengguna === (string) $id;
});

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id_pengguna === (string) $id;
});

