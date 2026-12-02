@extends('layouts.app')

@section('title', 'Daftar User')

@section('content')
    <h4>Daftar User</h4>
    <table class="table table-bordered mt-3">
        <thead class="table-dark">
            <tr>
                <th>#</th>
                <th>Nama</th>
                <th>Role</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($users as $i => $user)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $user->name }}</td>
                    <td>
                        @if ($user->role === 'admin')
                            <span class="badge bg-danger">Admin</span>
                        @elseif ($user->role === 'operator')
                            <span class="badge bg-primary">Operator</span>
                        @else
                            <span class="badge bg-secondary">User</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="text-center">Tidak ada data user.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
