<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;



class AuthController extends Controller
{
    public function showRegister(){
        return view("auth.register");
    }

    public function register(Request $request){

        $request->validate([
            "name"=>"required|string|max:100",
            "email"=>"required|email|unique:users,email",
            "password"=>"required|min:6|confirmed",

        ]);


        $user= User::create([
            "name"=>$request->name,
            "email"=>$request->email,
            "password"=>Hash::make($request->password),
        ]);

        Auth::login($user);


        return redirect('/items')->with("success","registered and login successfully");
    }

    public function showLogin(){
        return view('/auth.login');
    }
    public function login(Request $request){
        // validate the request,so that it will real
        $request->validate([
            "email"=>"required|email",
            "password"=>"required"
        ]);

        $credentials = $request->only("email", "password");
        if(Auth::attempt($credentials)){

            return redirect("/items")->with("success", "login successful");
        };

        return back()->withErrors([
            "email" => "Invalid email or password",
        ])->onlyInput('email');
    }

    public function logout (Request $request){
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('success', "logout successfully");
    }
}
