#version 450

layout(std430, set = 0, binding = 1) readonly buffer Held { uint held[]; };

layout(location = 0) out vec4 out_color;

void main()
{
    out_color = vec4(vec3(float(held[uint(gl_FragCoord.x)]) / 255.0), 1.0);
}
